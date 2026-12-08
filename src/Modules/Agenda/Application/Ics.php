<?php

declare(strict_types=1);

namespace App\Modules\Agenda\Application;

use App\Modules\Agenda\Domain\Entity\Event;
use App\Modules\Agenda\Domain\Enum\AttendeeStatus;

/**
 * Événement au format iCalendar (RFC 5545), pour l'ajouter à Outlook,
 * Google Agenda ou au calendrier du téléphone.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Ics
{
    private const PARTSTAT = [
        'needs_action' => 'NEEDS-ACTION',
        'accepted' => 'ACCEPTED',
        'tentative' => 'TENTATIVE',
        'declined' => 'DECLINED',
    ];

    public static function event(Event $event, string $product, string $host): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//'.self::text($product).'//Agenda//FR', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'BEGIN:VEVENT'];
        $lines[] = 'UID:'.$event->getId().'@'.$host;
        $lines[] = 'DTSTAMP:'.gmdate('Ymd\THis\Z');
        if ($event->isAllDay()) {
            $lines[] = 'DTSTART;VALUE=DATE:'.$event->getStartsAt()->format('Ymd');
            $lines[] = 'DTEND;VALUE=DATE:'.$event->getEndsAt()->modify('+1 day')->format('Ymd');
        } else {
            $lines[] = 'DTSTART:'.$event->getStartsAt()->format('Ymd\THis\Z');
            $lines[] = 'DTEND:'.$event->getEndsAt()->format('Ymd\THis\Z');
        }
        if (null !== ($rule = $event->getRecurrence()->rrule())) {
            $rrule = 'RRULE:FREQ='.$rule.';INTERVAL='.$event->getRecurrenceInterval();
            if (null !== ($until = $event->getRecurrenceUntil())) {
                $rrule .= ';UNTIL='.$until->format('Ymd').'T235959Z';
            }
            $lines[] = $rrule;
            foreach ($event->getExceptions() as $day) {
                $occurrence = new \DateTimeImmutable($day.' '.$event->getStartsAt()->setTimezone(Occurrences::zone($event))->format('H:i:s'), Occurrences::zone($event));
                $lines[] = $event->isAllDay() ? 'EXDATE;VALUE=DATE:'.str_replace('-', '', $day) : 'EXDATE:'.$occurrence->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
            }
        }
        $lines[] = 'SUMMARY:'.self::text($event->getTitle());
        if (null !== $event->getLocation()) {
            $lines[] = 'LOCATION:'.self::text($event->getLocation());
        }
        $description = trim(($event->getDescription() ?? '')."\n".($event->getVideoUrl() ?? ''));
        if ('' !== $description) {
            $lines[] = 'DESCRIPTION:'.self::text($description);
        }
        if (null !== $event->getVideoUrl()) {
            $lines[] = 'URL:'.$event->getVideoUrl();
        }
        if ('private' === $event->getPrivacy()->value) {
            $lines[] = 'CLASS:PRIVATE';
        }
        if (null !== ($organizer = $event->getOrganizer())) {
            $lines[] = 'ORGANIZER;CN='.self::param(self::name($organizer)).':mailto:'.$organizer->getEmail();
        }
        foreach ($event->getAttendees() as $attendee) {
            $user = $attendee->getUser();
            $status = self::PARTSTAT[$attendee->getStatus()->value] ?? self::PARTSTAT[AttendeeStatus::NEEDS_ACTION->value];
            $lines[] = 'ATTENDEE;CN='.self::param(self::name($user)).';PARTSTAT='.$status.':mailto:'.$user->getEmail();
        }
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    private static function name(\App\Entity\User $user): string
    {
        return trim($user->getFirstName().' '.$user->getLastName()) ?: (string) $user->getUsername();
    }

    /** Texte échappé (virgule, point-virgule, barre oblique inverse, retour à la ligne). */
    private static function text(string $value): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\\,', '\\n', '\\n'], $value);
    }

    private static function param(string $value): string
    {
        return '"'.str_replace(['"', "\r", "\n"], ["'", ' ', ' '], $value).'"';
    }

    /** Lignes de 75 octets au plus, sans couper un caractère UTF-8. */
    private static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $out = '';
        $current = '';
        foreach (mb_str_split($line) as $char) {
            if (strlen($current.$char) > ('' === $out ? 75 : 74)) {
                $out .= ('' === $out ? '' : "\r\n ").$current;
                $current = '';
            }
            $current .= $char;
        }

        return $out."\r\n ".$current;
    }
}

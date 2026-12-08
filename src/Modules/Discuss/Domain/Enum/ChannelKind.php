<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Domain\Enum;

/**
 * Nature d'une conversation : canal public (ouvert à tous), canal privé (sur invitation), messages directs (deux personnes ou un petit groupe).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum ChannelKind: string
{
    case PUBLIC = 'public';
    case PRIVATE = 'private';
    case DIRECT = 'direct';
}

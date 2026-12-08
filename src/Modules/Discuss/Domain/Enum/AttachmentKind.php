<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Domain\Enum;

/**
 * Nature d'une pièce jointe : document, image, note vocale.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum AttachmentKind: string
{
    case FILE = 'file';
    case IMAGE = 'image';
    case VOICE = 'voice';
}

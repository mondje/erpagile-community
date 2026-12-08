<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Enum;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum TaskStage: string
{
    case TODO = 'todo';
    case IN_PROGRESS = 'in_progress';
    case REVIEW = 'review';
    case DONE = 'done';
}

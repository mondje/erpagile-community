<?php

declare(strict_types=1);

namespace App\Shared\Enum;

/**
 * Menu node type — determines where and how it is displayed on the front end.
 *
 * TOP_LEVEL: Item in the module's horizontal bar (e.g., "Pipeline", "Analysis")
 * DROPDOWN_ITEM: Child of a TOP_LEVEL, displayed in the dropdown menu
 * SIDEBAR_SECTION: Section header in the contextual sidebar (non-clickable)
 * SIDEBAR_ITEM: Clickable item in the contextual sidebar (e.g., Configuration)
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum MenuType: string
{
    case TOP_LEVEL = 'top_level';
    case DROPDOWN_ITEM = 'dropdown_item';
    case SIDEBAR_SECTION = 'sidebar_section';
    case SIDEBAR_ITEM = 'sidebar_item';
}

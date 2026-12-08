<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Enum;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum InvoiceType: string
{
    case CUSTOMER_INVOICE = 'customer_invoice';
    case SUPPLIER_BILL = 'supplier_bill';
    case CUSTOMER_REFUND = 'customer_refund';
    case SUPPLIER_REFUND = 'supplier_refund';
}

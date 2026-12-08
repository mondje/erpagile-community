<?php

namespace App\Shared\Enum;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 *
 * @description This enum defines the type of customer in the application.
 * It is used to differentiate between a company and an individual customer.
 * The enum values are used in the Customer entity to enforce type constraints and validation rules.
 * The enum also provides a way to ensure that only valid customer types are used throughout the application.
 * The enum values are used in the database schema to define the type of customer.
 * It is referenced in the Customer entity with the `enumType` attribute in the ORM mapping.
 * It is also used in validation constraints to ensure that the customer type is one of the defined values.
 * The enum values are also used in the API documentation to provide clear information about the possible customer types.
 */
enum CustomerType: string
{
    case COMPANY = 'company';
    case INDIVIDUAL = 'individual';
}

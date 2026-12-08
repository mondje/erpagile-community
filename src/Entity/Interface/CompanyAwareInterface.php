<?php

namespace App\Entity\Interface;

use App\Entity\Company;

interface CompanyAwareInterface
{
    public function getCompany(): ?Company;
}

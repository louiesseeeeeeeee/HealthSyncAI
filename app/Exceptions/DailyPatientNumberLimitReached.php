<?php

namespace App\Exceptions;

use RuntimeException;

class DailyPatientNumberLimitReached extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The daily QC patient-number sequence has reached its limit.');
    }
}

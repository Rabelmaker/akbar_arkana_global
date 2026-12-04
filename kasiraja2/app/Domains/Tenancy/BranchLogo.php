<?php

namespace App\Domains\Tenancy;

class BranchLogo extends BranchPaymentQr
{
    protected const INPUT = 'logo';

    protected const FIELD = 'logo_key';

    protected const DIRECTORY = 'branch-logo';

    protected const MIN_SIZE = 32;

    protected const MANAGE_READ = false;
}

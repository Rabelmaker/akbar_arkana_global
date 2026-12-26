<?php

use App\Domains\Subscription\SandboxReferralFixtures;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        SandboxReferralFixtures::backfill();
    }

    public function down(): void
    { /* Classification fixes must not turn sandbox fixtures into real referrals. */
    }
};

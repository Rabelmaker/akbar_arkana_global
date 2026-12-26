<?php

namespace App\Support;

class DemoEnvironment
{
    public static function allowed(): bool
    {
        return app()->environment('local', 'testing') || (app()->environment('staging') && config('staging.showcase_enabled', false));
    }
}

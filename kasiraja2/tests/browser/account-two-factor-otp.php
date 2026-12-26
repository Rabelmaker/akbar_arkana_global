<?php
require 'vendor/autoload.php'; echo (new PragmaRX\Google2FA\Google2FA)->getCurrentOtp(trim(stream_get_contents(STDIN)));

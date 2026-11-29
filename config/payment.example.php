<?php

return [
    'bank_id' => getenv('EFOOTBALL_BANK_ID') ?: '',
    'account_no' => getenv('EFOOTBALL_BANK_ACCOUNT') ?: '',
    'account_name' => getenv('EFOOTBALL_BANK_ACCOUNT_NAME') ?: '',
    'merchant_name' => 'Efootball Store',
];

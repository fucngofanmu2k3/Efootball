<?php

return [
    'app_url' => getenv('EFOOTBALL_APP_URL') ?: 'http://localhost/Efootball',
    'smtp_host' => getenv('EFOOTBALL_SMTP_HOST') ?: 'smtp.gmail.com',
    'smtp_port' => (int) (getenv('EFOOTBALL_SMTP_PORT') ?: 465),
    'smtp_username' => getenv('EFOOTBALL_SMTP_USER') ?: '',
    'smtp_password' => getenv('EFOOTBALL_SMTP_PASSWORD') ?: '',
    'from_email' => getenv('EFOOTBALL_FROM_EMAIL') ?: '',
    'from_name' => 'Efootball Store',
];

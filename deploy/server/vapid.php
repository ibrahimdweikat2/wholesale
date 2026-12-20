<?php

// Prints a new pair of keys for the notifications (VAPID), as two lines for the .env file.
// setup.sh runs it before there is a release, so it uses nothing but PHP itself.
$key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
if ($key === false) {
    fwrite(STDERR, 'PHP could not make a key: '.openssl_error_string().PHP_EOL);
    exit(1);
}

$parts = openssl_pkey_get_details($key)['ec'];
$number = fn (string $name): string => str_pad($parts[$name], 32, "\0", STR_PAD_LEFT);
$text = fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

echo 'VAPID_PUBLIC_KEY='.$text("\x04".$number('x').$number('y')).PHP_EOL;
echo 'VAPID_PRIVATE_KEY='.$text($number('d')).PHP_EOL;

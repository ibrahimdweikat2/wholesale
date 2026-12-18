<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | The load balancer, CDN or reverse proxy in front of the API: IP addresses
    | or CIDR ranges separated by commas, or "*" when only the proxy can reach
    | this server. Without it every visitor seems to have the address of the
    | proxy (they then share the sign-in and apply limits) and links start with
    | http://. Leave it empty when nothing stands in front of the API: anybody
    | could choose their own address otherwise.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];

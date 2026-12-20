<?php

// Project settings. Values come from .env so each environment (laptop, test, production) can differ.
return [
    // Hosts from which the server may download a listing picture. Empty = any PUBLIC host
    // (private, loopback and link-local addresses are always refused).
    // Example in .env:  ALLOWED_IMAGE_HOSTS=images.unsplash.com,cdn.campusmarket.cm
    'image_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('ALLOWED_IMAGE_HOSTS', ''))))),

    'image_max_bytes' => 1_000_000,
];

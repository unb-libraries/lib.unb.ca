<?php

/**
 * @file
 * Include prod-environment-only settings here.
 */

$settings['config_readonly'] = TRUE;
$settings['trusted_host_patterns'] = [
  '^lib.unb.ca$',
  '^127\.0\.0\.1$',
  '^10\.244\.[0-9]+\.[0-9]+$',
];

// Only harvest eResources records in production.
$settings['eresources_harvest_enabled'] = TRUE;

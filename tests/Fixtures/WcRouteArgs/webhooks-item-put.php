<?php
/**
 * Arguments WooCommerce registers for PUT /wc/v3/webhooks/{id}.
 *
 * Captured from WooCommerce 11.3.2 on WordPress 7.2.
 * Callables are replaced with marker strings; the schema whitelist drops those
 * keys either way.
 *
 * Generated — do not hand-edit. See regenerate.php in this directory.
 */

return array(
  'id' => 
  array(
    'description' => 'Unique identifier for the resource.',
    'type' => 'integer',
  ),
  'name' => 
  array(
    'validate_callback' => 'rest_validate_request_arg',
    'sanitize_callback' => 'rest_sanitize_request_arg',
    'description' => 'A friendly name for the webhook.',
    'type' => 'string',
  ),
  'status' => 
  array(
    'validate_callback' => 'rest_validate_request_arg',
    'sanitize_callback' => 'rest_sanitize_request_arg',
    'description' => 'Webhook status.',
    'type' => 'string',
    'enum' => 
    array(
      0 => 'active',
      1 => 'paused',
      2 => 'disabled',
    ),
  ),
  'topic' => 
  array(
    'validate_callback' => 'rest_validate_request_arg',
    'sanitize_callback' => 'rest_sanitize_request_arg',
    'description' => 'Webhook topic.',
    'type' => 'string',
  ),
  'secret' => 
  array(
    'validate_callback' => 'rest_validate_request_arg',
    'sanitize_callback' => 'rest_sanitize_request_arg',
    'description' => 'Secret key used to generate a hash of the delivered webhook and provided in the request headers. This will default to a MD5 hash from the current user\'s ID|username if not provided.',
    'type' => 'string',
  ),
);

<?php
/**
 * Arguments WooCommerce registers for GET /wc/v3/webhooks.
 *
 * Captured from WooCommerce 11.3.2 on WordPress 7.2.
 * Callables are replaced with marker strings; the schema whitelist drops those
 * keys either way.
 *
 * Generated — do not hand-edit. See regenerate.php in this directory.
 */

return array(
  'context' => 
  array(
    'description' => 'Scope under which the request is made; determines fields present in response.',
    'type' => 'string',
    'sanitize_callback' => 'sanitize_key',
    'validate_callback' => 'rest_validate_request_arg',
    'enum' => 
    array(
      0 => 'view',
      1 => 'edit',
    ),
    'default' => 'view',
  ),
  'page' => 
  array(
    'description' => 'Current page of the collection.',
    'type' => 'integer',
    'default' => 1,
    'sanitize_callback' => 'absint',
    'validate_callback' => 'rest_validate_request_arg',
    'minimum' => 1,
  ),
  'per_page' => 
  array(
    'description' => 'Maximum number of items to be returned in result set.',
    'type' => 'integer',
    'default' => 10,
    'minimum' => 1,
    'maximum' => 100,
    'sanitize_callback' => 'absint',
    'validate_callback' => 'rest_validate_request_arg',
  ),
  'search' => 
  array(
    'description' => 'Limit results to those matching a string.',
    'type' => 'string',
    'sanitize_callback' => 'sanitize_text_field',
    'validate_callback' => 'rest_validate_request_arg',
  ),
  'after' => 
  array(
    'description' => 'Limit response to resources published after a given ISO8601 compliant date.',
    'type' => 'string',
    'format' => 'date-time',
    'validate_callback' => 'rest_validate_request_arg',
  ),
  'before' => 
  array(
    'description' => 'Limit response to resources published before a given ISO8601 compliant date.',
    'type' => 'string',
    'format' => 'date-time',
    'validate_callback' => 'rest_validate_request_arg',
  ),
  'exclude' => 
  array(
    'description' => 'Ensure result set excludes specific IDs.',
    'type' => 'array',
    'items' => 
    array(
      'type' => 'integer',
    ),
    'default' => 
    array(
    ),
    'sanitize_callback' => 'wp_parse_id_list',
  ),
  'include' => 
  array(
    'description' => 'Limit result set to specific ids.',
    'type' => 'array',
    'items' => 
    array(
      'type' => 'integer',
    ),
    'default' => 
    array(
    ),
    'sanitize_callback' => 'wp_parse_id_list',
  ),
  'offset' => 
  array(
    'description' => 'Offset the result set by a specific number of items. Takes precedence over the page parameter.',
    'type' => 'integer',
    'sanitize_callback' => 'absint',
    'validate_callback' => 'rest_validate_request_arg',
  ),
  'order' => 
  array(
    'description' => 'Order sort attribute ascending or descending.',
    'type' => 'string',
    'default' => 'desc',
    'enum' => 
    array(
      0 => 'asc',
      1 => 'desc',
    ),
    'validate_callback' => 'rest_validate_request_arg',
  ),
  'orderby' => 
  array(
    'description' => 'Sort collection by object attribute.',
    'type' => 'string',
    'default' => 'date',
    'enum' => 
    array(
      0 => 'date',
      1 => 'id',
      2 => 'title',
    ),
    'validate_callback' => 'rest_validate_request_arg',
  ),
  'status' => 
  array(
    'default' => 'all',
    'description' => 'Limit result set to webhooks assigned a specific status.',
    'type' => 'string',
    'enum' => 
    array(
      0 => 'all',
      1 => 'active',
      2 => 'paused',
      3 => 'disabled',
    ),
    'sanitize_callback' => 'sanitize_key',
    'validate_callback' => 'rest_validate_request_arg',
  ),
);

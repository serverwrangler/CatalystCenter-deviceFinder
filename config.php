<?php
// config.php

// Example base URL: https://catalystcenter.domain.local
define('DNAC_BASE_URL', getenv('DNAC_BASE_URL') ?: 'https://catalystcenter.domain.local');

// Create a read-only account in Catalyst Center with least privilege needed
define('DNAC_USERNAME', getenv('DNAC_USERNAME') ?: '');
define('DNAC_PASSWORD', getenv('DNAC_PASSWORD') ?: '');

// TLS verification: set to true in production (and install the proper CA bundle).
define('DNAC_VERIFY_TLS', true);

// Token cache location (server-writable). For multi-user, consider Redis/APCu.
define('DNAC_TOKEN_CACHE_FILE', __DIR__ . '/.dnac_token_cache.json');

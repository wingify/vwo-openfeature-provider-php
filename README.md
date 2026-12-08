## Wingify OpenFeature Provider PHP

[![Latest Stable Version](https://img.shields.io/packagist/v/wingify/wingify-openfeature-provider-php.svg)](https://packagist.org/packages/wingify/wingify-openfeature-provider-php)
[![License](https://img.shields.io/badge/License-Apache%202.0-blue.svg)](http://www.apache.org/licenses/LICENSE-2.0)

[OpenFeature](https://openfeature.dev/) is a vendor-neutral API for feature flags. This provider connects the [OpenFeature PHP SDK](https://github.com/open-feature/php-sdk) to the [Wingify FME PHP SDK](https://github.com/wingify/wingify-fme-php-sdk).

Use OpenFeature in your application; Wingify evaluates flags and experiments behind the provider.

### Requirements

- PHP `^8.0`
- [open-feature/sdk](https://packagist.org/packages/open-feature/sdk) `^2.4`
- [wingify/wingify-fme-php-sdk](https://packagist.org/packages/wingify/wingify-fme-php-sdk) `^2.0`

### Installation

```bash
composer require wingify/wingify-openfeature-provider-php
```

Composer installs `open-feature/sdk` and `wingify/wingify-fme-php-sdk` as dependencies.

## Usage

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use OpenFeature\OpenFeatureAPI;
use OpenFeature\implementation\flags\Attributes;
use OpenFeature\implementation\flags\EvaluationContext;
use WingifyOpenFeatureProvider\WingifyProvider;
use wingify\Wingify;

$wingifyClient = Wingify::init([
    'sdkKey' => 'your-sdk-key-here',
    'accountId' => '123456',
]);

if ($wingifyClient === null) {
    throw new RuntimeException('Failed to initialize Wingify client');
}

$api = OpenFeatureAPI::getInstance();
$api->setProvider(new WingifyProvider($wingifyClient));

$context = new EvaluationContext('userId1', new Attributes([
    'customVariables' => ['name' => 'Ashley'],
]));

$client = $api->getClient();

// Feature on/off (omit attribute `key`)
$enabled = $client->getBooleanValue('feature_key', false, $context);

// Named variable — set attribute `key` to the Wingify variable name
$contextWithVariable = new EvaluationContext('userId1', new Attributes([
    'key' => 'string_variable',
]));
$label = $client->getStringValue('feature_key', '', $contextWithVariable);

// Evaluation details include reason and flag metadata when available
$details = $client->getBooleanDetails('feature_key', false, $context);
```

### Evaluation context

| OpenFeature | Wingify SDK |
| --- | --- |
| `targetingKey` (or attribute `id` / `user.id`) | `id` |
| Attribute `key` | Variable name (if omitted, boolean resolves to feature on/off) |
| `customVariables`, `userAgent`, `ipAddress`, etc. | Copied to the Wingify context |

A user id is required for consistent bucketing. Pass it as `targetingKey`, attribute `id`, or `user.id`; without one of those the provider returns the default.

### Flag metadata

Successful flag evaluations can attach Wingify session identifiers to OpenFeature evaluation details (`get*Details()`). This provider targets [open-feature/sdk](https://github.com/open-feature/php-sdk) **2.4+**, which exposes them via `EvaluationDetails::getMetadata()`.

| Key | Type | Source |
| --- | --- | --- |
| `sessionId` | int | `GetFlagResultUtil::getSessionId()` |
| `uuid` | string | `GetFlagResultUtil::getUuid()` |

```php
$details = $client->getBooleanDetails('feature_key', false, $context);
print_r($details->getMetadata());
// ['sessionId' => 1700000000, 'uuid' => '...']
```

If evaluation fails or the user id is missing, metadata may be empty.

## Development

Install git hooks (optional):

```bash
composer run-script start
```

Run unit tests:

```bash
composer test
```

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## Contributing

Please read [CONTRIBUTING.md](CONTRIBUTING.md) before opening a pull request.

## Code of Conduct

See [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md).

## License

[Apache License, Version 2.0](LICENSE)

Copyright 2024–2026 Wingify Software Pvt. Ltd.
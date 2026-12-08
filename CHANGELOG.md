# Changelog

All notable changes to [wingify/wingify-openfeature-provider-php](https://packagist.org/packages/wingify/wingify-openfeature-provider-php) are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.1.0] - 2026-12-08

First public release of the Wingify provider for the [OpenFeature PHP SDK](https://github.com/open-feature/php-sdk).

### Added

- `WingifyProvider`, an OpenFeature `Provider` implementation backed by [wingify/wingify-fme-php-sdk](https://packagist.org/packages/wingify/wingify-fme-php-sdk).
- Flag resolution for boolean, string, integer, float, and object types via `WingifyClient::getFlag()`.
- Constructor validation for an initialized `WingifyClient` instance (including a `getFlag()` contract check).
- Wingify session metadata (`sessionId`, `uuid`) on `ResolutionDetails`, available through `EvaluationDetails::getMetadata()` when using `open-feature/sdk` **2.4+**.
- Runtime dependencies: PHP `^8.0`, `open-feature/sdk` `^2.4`, and `wingify/wingify-fme-php-sdk` `^2.0`.
<a href="https://comfino.pl">
  <img src="assets/comfinopay_logo.svg" alt="ComfinoPay" width="260">
</a>

# ComfinoPay - payment gateway for PrestaShop

**Installment payments, buy now pay later (BNPL) and corporate financing for your PrestaShop store.**

[![Tests](https://github.com/comfino/PrestaShop/workflows/Tests/badge.svg)](https://github.com/comfino/PrestaShop/actions)
[![PHP Version](https://img.shields.io/badge/php-7.1%20to%208.5-blue.svg)](https://www.php.net/)
[![License](https://img.shields.io/badge/license-OSL--3.0-green.svg)](LICENSE)

> **Notice:** The 4.x line is the **last one compatible with PHP 7.1**. The upcoming version 5.0.0 will require **PHP 8.1 or higher** and **PrestaShop 8.0 or higher** (PrestaShop 1.6.x and 1.7.x will no longer be supported). Please plan your environment upgrade accordingly — this is especially important for PrestaShop, where a majority of active shops still run an end-of-life PHP version.

PrestaShop payment module for ComfinoPay deferred payments gateway - installment payments, buy now pay later (BNPL) and corporate payments.

## Installation

### Polish

[Installation guide (Polish)](https://github.com/comfino/PrestaShop/blob/master/docs/comfino.pl.md)

### English

[Installation guide (English)](https://github.com/comfino/PrestaShop/blob/master/docs/comfino.en.md)

## Compatibility

### Current version (4.5.0 — last PHP 7.1 compatible release line)

- **PrestaShop**: 1.6.x, 1.7.x, 8.x, 9.x (minimal supported version of PrestaShop is 1.6.1.11)
- **PHP**: 7.1 or higher
- **PHP extensions**: ctype, curl, json, mbstring, zlib

### Upcoming version (5.0.0)

- **PrestaShop**: 8.0 or higher, 8.x, 9.x (PrestaShop 1.6.x and 1.7.x will not be supported)
- **PHP**: 8.1 or higher
- **PHP extensions**: ctype, curl, json, sodium, zlib

For legacy environments the latest version of the plugin compatible with PHP 5.6 and PrestaShop 1.6.0.14+: [3.6.1](https://github.com/comfino/PrestaShop/releases/tag/3.6.1)   
It can be downloaded from here: [comfino.zip](https://github.com/comfino/PrestaShop/releases/download/3.6.1/comfino.zip)  
We strongly recommend upgrading your store environment to at least version 1.7.8.11 and using plugins version 4.x.

## Order cancellations

A canceled order is reported to ComfinoPay at once. If ComfinoPay cannot be reached, the cancellation waits in the
module and is sent again later, so it reaches ComfinoPay with a delay instead of being lost. Waiting cancellations are
sent after the next status update from ComfinoPay, by the hourly task of the "Cron tasks manager" module (cronjobs) when
it is installed, or with the button on the Plugin diagnostics tab.

Without the "Cron tasks manager" module, a system cron job can call the module's `processqueue` address. The request is
a POST with a JSON body holding the current Unix time, signed with the shop's API key (HMAC-SHA3-256) and accepted for
5 minutes:

```bash
API_KEY='your production API key'
BODY="{\"tenantKey\":null,\"timestamp\":$(date +%s)}"
SIGNATURE=$(printf '%s' "$BODY" | openssl dgst -sha3-256 -hmac "$API_KEY" | sed 's/^.* //')

curl -X POST -H 'Content-Type: application/json' -H "CR-HMAC-Signature: $SIGNATURE" --data "$BODY" \
    'https://your-shop.example/module/comfino/processqueue'
```

Page caches must not cache the module addresses `/module/comfino/widgetsession`, `/module/comfino/paywalltoken`,
`/module/comfino/processqueue` and `/module/comfino/sdkstatus`.

## Requests from ComfinoPay

A signed status notification (`module/comfino/transactionstatus`) is answered with `200` and a JSON body holding the
order's items and totals (`cart`, `order.totalAmount`, `order.currency`, the stored financing offer) and the order status
now. When the order cannot be read, the answer is `204` and the status is applied anyway. Before an order is marked paid
(status `ACCEPTED`), the module compares the amount sent to ComfinoPay when the order was created and the order amount
reported in the notification with the order total; on a difference the order keeps its state, gets a private note with
both amounts, and the answer is still successful.

## External services

The module contacts ComfinoPay (the API and the script server `sdk.comfino.pl`) only after an API key is entered in its
settings. What is sent, and when, is listed in the "External services" section of
[docs/comfino.en.md](docs/comfino.en.md).

## Development

### Requirements

- PHP 7.1 or higher
- PrestaShop 1.6.1.11 or higher
- PHP extensions: ctype, curl, json, mbstring, zlib
- Docker and Docker Compose (for local development)

### Local development setup

```bash
# Start development environment.
docker-compose up -d

# Install dependencies.
./bin/composer install

# Run tests.
./bin/composer test

# Run tests with coverage.
XDEBUG_MODE=coverage ./bin/phpunit --coverage-html coverage
```

### Running tests

```bash
# Using Composer.
./bin/composer test

# Direct PHPUnit execution.
./bin/phpunit

# With specific test file.
./bin/phpunit tests/MainTest.php

# With coverage report.
XDEBUG_MODE=coverage ./bin/phpunit --coverage-html coverage
```

### Code style

```bash
# Fix code style (follows PrestaShop coding standards).
./bin/csfixer

# Check without fixing.
./vendor/bin/php-cs-fixer fix --dry-run
```

## Contributing

1. Fork the repository
2. Create your feature branch (`git checkout -b feature/amazing-feature`)
3. Commit your changes (`git commit -m 'Add amazing feature'`)
4. Push to the branch (`git push origin feature/amazing-feature`)
5. Open a Pull Request

All pull requests are automatically tested against the minimum (7.1) and maximum (8.5) supported PHP versions with both lowest and stable dependencies. Starting with version 5.0.0, the minimum supported PHP version will be 8.1.

## License

This project is licensed under the Open Software License 3.0 - see the [LICENSE](LICENSE) file for details.

## Support

- Documentation (Polish): [ComfinoPay PrestaShop plugin documentation](https://comfino.pl/plugins/PrestaShop/pl)
- Documentation (English): [ComfinoPay PrestaShop plugin documentation](https://comfino.pl/plugins/PrestaShop/en)
- Issues: [GitHub Issues](https://github.com/comfino/PrestaShop/issues)
- Website: https://comfino.pl

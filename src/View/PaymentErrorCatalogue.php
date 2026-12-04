<?php
/**
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/OSL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to https://devdocs.prestashop.com/ for more information.
 *
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

namespace Comfino\View;

use Comfino\Api\Exception\TooManyRequests;
use Comfino\Api\HttpErrorExceptionInterface;
use Comfino\Common\Exception\ConnectionTimeout;
use Comfino\Main;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Fixed list of the errors the payment error page can show. The page receives only a code and resolves the message
 * here, so no text from the URL (or from an API response) is ever shown to the shopper; an unknown code is rejected.
 */
final class PaymentErrorCatalogue
{
    public const TECHNICAL = 'technical';
    public const CONFIGURATION = 'configuration';
    public const OUTAGE = 'outage';

    /**
     * Code of the error page message for an order creation failure (same grouping as ApiClient::processApiError()).
     */
    public static function getCodeForException(\Throwable $exception): string
    {
        if ($exception instanceof ConnectionTimeout || !$exception instanceof HttpErrorExceptionInterface) {
            return self::TECHNICAL;
        }

        $statusCode = $exception->getStatusCode();

        if ($statusCode < 500 && !$exception instanceof TooManyRequests) {
            return $statusCode === 404 ? self::TECHNICAL : self::CONFIGURATION;
        }

        return $statusCode < 504 ? self::OUTAGE : self::TECHNICAL;
    }

    public static function isKnownCode(string $code): bool
    {
        return in_array($code, [self::TECHNICAL, self::CONFIGURATION, self::OUTAGE], true);
    }

    /**
     * Translated message of a code, or null for an unknown code.
     */
    public static function getMessage(string $code): ?string
    {
        switch ($code) {
            case self::TECHNICAL:
                return Main::translate('There was a technical problem. Please try again in a moment and it should work!');
            case self::CONFIGURATION:
                return Main::translate('We have a configuration problem. The store is already working on a solution!');
            case self::OUTAGE:
                return Main::translate('It looks like we have an outage. We\'ll fix it as soon as possible!');
            default:
                return null;
        }
    }
}

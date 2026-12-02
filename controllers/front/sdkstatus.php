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

use Comfino\Sdk\SdkAvailability;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * POST comfino/sdkstatus: the shop's own checkout or product page reports that the shopper's browser could not load the
 * ComfinoPay CDN ("failed"), or could again ("recovered"). Same-origin only, no secret (the product page may come from a
 * full-page cache), never cached, always an empty response.
 */
class ComfinoSdkstatusModuleFrontController extends ModuleFrontController
{
    public function postProcess(): void
    {
        parent::postProcess();

        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private', true);
        header('Pragma: no-cache', true);

        $status = 404;
        $requestMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));

        if ($this->module instanceof Comfino && $this->module->active) {
            try {
                $status = SdkAvailability::handleStatusRequest(
                    $requestMethod,
                    $requestMethod === 'POST' ? (string) file_get_contents('php://input', false, null, 0, 1025) : '',
                    isset($_SERVER['HTTP_ORIGIN']) ? (string) $_SERVER['HTTP_ORIGIN'] : null,
                    isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : null,
                    isset($_SERVER['HTTP_SEC_FETCH_SITE']) ? (string) $_SERVER['HTTP_SEC_FETCH_SITE'] : null,
                    SdkAvailability::getAllowedHosts()
                );
            } catch (\Throwable $e) {
                $status = 500;
            }
        }

        if ($status === 405) {
            header('Allow: POST');
        }

        http_response_code($status);

        exit;
    }
}

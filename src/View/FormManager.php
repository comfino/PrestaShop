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

use Comfino\Api\ApiClient;
use Comfino\Api\ApiService;
use Comfino\Api\Exception\AccessDenied;
use Comfino\Api\Exception\AuthorizationError;
use Comfino\Configuration\ConfigManager;
use Comfino\Configuration\SettingsManager;
use Comfino\FinancialProduct\ProductTypesListTypeEnum;
use Comfino\Main;
use Comfino\Update\UpdateManager;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class FormManager
{
    public static function getSettingsForm(\Comfino $module, array $params): string
    {
        $configTab = $params['config_tab'] ?? '';
        $formName = $params['form_name'] ?? 'submit_configuration';

        $helper = self::getHelperForm($module, $formName);
        $helper->fields_value['active_tab'] = $configTab;

        foreach (ConfigManager::CONFIG_OPTIONS as $options) {
            foreach ($options as $optionName => $optionType) {
                // API keys are never written into the page (masked fields, see ApiKeyField).
                if ($optionName === 'COMFINO_API_KEY' || $optionName === 'COMFINO_SANDBOX_API_KEY') {
                    $helper->fields_value[$optionName] = '';

                    continue;
                }

                $helper->fields_value[$optionName] = ConfigManager::getConfigurationValue($optionName);

                if (($optionName === 'COMFINO_WIDGET_OFFER_TYPES' || $optionName === 'COMFINO_CHECKOUT_PRODUCT_TYPES') &&
                    is_array($helper->fields_value[$optionName])
                ) {
                    foreach ($helper->fields_value[$optionName] as $optionValue) {
                        $helper->fields_value["{$optionName}_{$optionValue}"] = $optionValue;
                    }
                }
            }
        }

        $messages = [];

        switch ($configTab) {
            case 'payment_settings':
                if (ConfigManager::isSandboxMode()) {
                    $messages['warning'] = Main::translate('Developer mode is active. You are using test environment.');
                }

                break;

            case 'sale_settings':
            case 'widget_settings':
                if (!isset($params['offer_types'][$configTab])) {
                    $params['offer_types'][$configTab] = SettingsManager::getProductTypesSelectList(
                        $configTab === 'sale_settings'
                            ? ProductTypesListTypeEnum::LIST_TYPE_PAYWALL
                            : ProductTypesListTypeEnum::LIST_TYPE_WIDGET
                    );
                }
                if (!isset($params['widget_types'])) {
                    $params['widget_types'] = SettingsManager::getWidgetTypesSelectList();
                }

                break;

            case 'plugin_diagnostics':
                $infoMessages = [];
                $successMessages = [];
                $warningMessages = [];
                $errorMessages = [];

                $updateInfo = UpdateManager::checkForUpdates();
                $githubVersion = !empty($updateInfo['github_version']) ? $updateInfo['github_version'] : null;
                $githubVersionCheckedAt = !empty($updateInfo['checked_at']) ? $updateInfo['checked_at'] : null;
                $releaseNotesUrl = !empty($updateInfo['release_notes_url'])
                    ? $updateInfo['release_notes_url']
                    : 'https://github.com/comfino/prestashop/releases';

                $infoMessages[] = sprintf(
                    'PrestaShop ComfinoPay %s, PrestaShop %s, Symfony %s, PHP %s, web server %s, database %s',
                    ...array_values(ConfigManager::getEnvironmentInfo([
                        'plugin_version',
                        'shop_version',
                        'symfony_version',
                        'php_version',
                        'server_software',
                        'database_version',
                    ]))
                ) . '<hr>' . sprintf('<b>ComfinoPay API host:</b> %s', ApiClient::getInstance()->getApiHost());

                $infoMessages[] = sprintf(
                    '<b>Plugin build time:</b> %s UTC',
                    \DateTime::createFromFormat('U', COMFINO_BUILD_TS)->format('Y-m-d H:i:s')
                );
                $infoMessages[] = sprintf('<b>Shop domain:</b> %s', \Tools::getShopDomain());
                $infoMessages[] = sprintf('<b>Widget key:</b> %s', ConfigManager::getWidgetKey());

                if ($githubVersion !== null) {
                    $versionInfoRow = sprintf(
                        '<b>Latest available version:</b> <b style="color: %s">%s</b> (%s)',
                        version_compare($githubVersion, COMFINO_VERSION, '>') ? 'orange' : 'green',
                        $githubVersion,
                        version_compare($githubVersion, COMFINO_VERSION, '>')
                            ? sprintf('<a href="%s" target="_blank">Download from GitHub</a>', $releaseNotesUrl)
                            : 'up to date'
                    );

                    if ($githubVersionCheckedAt) {
                        $versionInfoRow .= sprintf(
                            ' <small style="color: #666">Last checked: %s UTC</small>',
                            \DateTime::createFromFormat('U', $githubVersionCheckedAt)->format('Y-m-d H:i:s')
                        );
                    }

                    $infoMessages[] = $versionInfoRow;
                } else {
                    $infoMessages[] = '<span style="color: #888">Checking...</span>';
                }

                $infoMessages[] = sprintf(
                    '<b>Cache root directory writable:</b> %s%s',
                    is_writable(Main::getCacheRootPath()) ? '<b style="color: green">YES</b>' : '<b style="color: red">NO</b>',
                    getenv('COMFINO_DEV_ENV') === 'TRUE' ? ' (<i>' . Main::getCacheRootPath() . '</i>)' : ''
                );
                $infoMessages[] = sprintf(
                    '<b>Cache directory writable:</b> %s%s',
                    is_writable(Main::getCachePath()) ? '<b style="color: green">YES</b>' : '<b style="color: red">NO</b>',
                    getenv('COMFINO_DEV_ENV') === 'TRUE' ? ' (<i>' . Main::getCachePath() . '</i>)' : ''
                );

                if (getenv('COMFINO_DEV_ENV') === 'TRUE') {
                    $infoMessages[] = sprintf(
                        '<b>Plugin dev-debug mode:</b> %s',
                        ConfigManager::useDevEnvVars() ? 'Yes' : 'No'
                    );

                    $psEnvVariables = ['PS_LANGUAGE', 'PS_COUNTRY', 'PS_DOMAIN', 'PS_VERSION', 'PS_DEV_MODE'];

                    $infoMessages[] = sprintf(
                        '<b>PrestaShop environment variables:</b><ul>%s</ul>',
                        implode('', array_map(
                            static function (string $envVariable): string {
                                return "<li><b>$envVariable</b> = \"" . getenv($envVariable) . '"</li>';
                            },
                            $psEnvVariables
                        ))
                    );

                    $infoMessages[] = sprintf(
                        '<b>Development environment variables:</b><ul>%s</ul>',
                        implode('', array_map(
                            static function (string $envVariable): string {
                                $varName = "COMFINO_$envVariable";
                                return "<li><b>$varName</b> = \"" . \Tools::safeOutput((string) getenv($varName)) . '"</li>';
                            },
                            ['DEV_ENV', 'DEV_API_HOST', 'DEV_SDK_CDN_BASE_URL', 'DEV_USE_UNMINIFIED_SCRIPTS']
                        ))
                    );

                    $internalOptions = '';

                    foreach (ConfigManager::getConfigurationValues('hidden_settings') as $optionName => $optionValue) {
                        if (is_array($optionValue) || is_bool($optionValue)) {
                            $optionValue = json_encode($optionValue);
                        }

                        $optionValue = (string) $optionValue;

                        if (strlen($optionValue) > 200) {
                            $optionValue = substr($optionValue, 0, 200) . '...';
                        }

                        // Stored values can be written remotely: escape them before they reach the HelperForm message.
                        $internalOptions .= '<li><b>' . \Tools::safeOutput($optionName) . '</b> = "' .
                            \Tools::safeOutput($optionValue) . '"</li>';
                    }

                    $infoMessages[] = "<b>Internal configuration options:</b><ul>$internalOptions</ul>";
                }

                if ($sandboxMode = ConfigManager::isSandboxMode()) {
                    $warningMessages[] = Main::translate('Developer mode is active. You are using test environment.');
                } else {
                    $successMessages[] = Main::translate('Production mode is active.');
                }

                if (!empty(ConfigManager::getApiKey())) {
                     $cacheInvalidateUrl = ApiService::getEndpointUrl('cacheInvalidate');
                     $configurationUrl = ApiService::getEndpointUrl('configuration');

                    try {
                        if (ApiClient::getInstance()->isShopAccountActive($cacheInvalidateUrl, $configurationUrl)) {
                            $successMessages[] = Main::translate(sprintf(
                                '%s account is active.',
                                $sandboxMode ? 'Test' : 'Production'
                            ));
                        } else {
                            $warningMessages[] = Main::translate(sprintf(
                                '%s account is not active.',
                                $sandboxMode ? 'Test' : 'Production'
                            ));
                        }
                    } catch (\Throwable $e) {
                        // API-supplied text: escaped, because HelperForm prints message slots as HTML.
                        $errorMessages[] = \Tools::safeOutput($e->getMessage());

                        if ($e instanceof AuthorizationError || $e instanceof AccessDenied) {
                            $errorMessages[] = Main::translate(sprintf(
                                'Invalid %s API key.',
                                $sandboxMode ? 'test' : 'production'
                            ));
                        }
                    }
                } else {
                    $errorMessages[] = Main::translate(sprintf(
                        '%s API key not present.',
                        $sandboxMode ? 'Test' : 'Production'
                    ));
                }

                if (count($infoMessages) > 0) {
                    $messages['description'] = implode('<br />', $infoMessages);
                }
                if (count($successMessages) > 0) {
                    $messages['success'] = implode('<br />', $successMessages);
                }
                if (count($warningMessages) > 0) {
                    $messages['warning'] = implode('<br />', $warningMessages);
                }
                if (count($errorMessages) > 0) {
                    $messages['error'] = implode('<br />', $errorMessages);
                }

                break;
        }

        if (count($messages) > 0) {
            $params['messages'] = $messages;
        }

        return $helper->generateForm(SettingsForm::getFormFields($params));
    }

    private static function getHelperForm(
        \Comfino $module,
        string $submitAction,
        ?string $formTemplateDir = null,
        ?string $formTemplate = null
    ): \HelperForm {
        $helper = new \HelperForm();
        $language = (int) \Configuration::get('PS_LANG_DEFAULT');

        $helper->module = $module;
        $helper->name_controller = $module->name;
        $helper->token = \Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = \AdminController::$currentIndex . '&configure=' . $module->name;

        // Language
        $helper->default_form_language = $language;
        $helper->allow_employee_form_lang = $language;

        // Title and toolbar
        $helper->title = $module->displayName;
        $helper->show_toolbar = true; // false -> Remove toolbar.
        $helper->toolbar_scroll = true; // yes - > Toolbar is always visible at the top of the screen.
        $helper->submit_action = $submitAction;
        $helper->toolbar_btn = [
            'save' => [
                'desc' => $module->l('Save'),
                'href' => \AdminController::$currentIndex . '&configure=' . $module->name . '&save' . $module->name .
                    '&token=' . \Tools::getAdminTokenLite('AdminModules'),
            ],
            'back' => [
                'href' => \AdminController::$currentIndex . '&token=' . \Tools::getAdminTokenLite('AdminModules'),
                'desc' => $module->l('Back to list'),
            ],
        ];

        if ($formTemplate !== null && $formTemplateDir !== null) {
            $helper->base_folder = $formTemplateDir;
            $helper->base_tpl = $formTemplate;
        }

        return $helper;
    }
}

<?php
/**
 * 2007-2025 PrestaShop
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/afl-3.0.php
 *
 * @author    Josraso <josraso@gmail.com>
 * @copyright 2007-2025 PrestaShop SA
 * @license   http://opensource.org/licenses/afl-3.0.php Academic Free License (AFL 3.0)
 * @version   v2.1.0
 * @date      2025-03-03 14:13:19
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class ShippingCalculator extends Module
{
    public function __construct()
    {
        $this->name = 'shippingcalculator';
        $this->tab = 'shipping_logistics';
        $this->version = '2.1.0';
        $this->author = 'Josraso';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = [
            'min' => '1.7',
            'max' => _PS_VERSION_
        ];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Product Shipping Calculator');
        $this->description = $this->l('Allows customers to calculate shipping costs for products before adding them to cart.');

        $this->confirmUninstall = $this->l('Are you sure you want to uninstall?');
    }

    public function install()
    {
        return parent::install() &&
            $this->registerHook('displayProductAdditionalInfo') &&
            $this->registerHook('header') &&
            Configuration::updateValue('SHIPPING_CALCULATOR_CARRIERS', '');
    }

    public function uninstall()
    {
        return parent::uninstall() &&
            Configuration::deleteByName('SHIPPING_CALCULATOR_CARRIERS');
    }

    public function getContent()
    {
        $output = '';

        if (Tools::isSubmit('submitShippingCalculatorModule')) {
            $selectedCarriers = Tools::getValue('SHIPPING_CALCULATOR_CARRIERS');
            if (is_array($selectedCarriers)) {
                $selectedCarriers = implode(',', $selectedCarriers);
            }
            Configuration::updateValue('SHIPPING_CALCULATOR_CARRIERS', $selectedCarriers);
            $output .= $this->displayConfirmation($this->l('Settings updated'));
        }

        return $output . $this->renderForm();
    }

    protected function renderForm()
    {
        $carriers = Carrier::getCarriers(
            $this->context->language->id,
            true,
            false,
            false,
            null,
            ALL_CARRIERS
        );

        $carrierOptions = [];
        foreach ($carriers as $carrier) {
            $carrierOptions[] = [
                'id_option' => $carrier['id_carrier'],
                'name' => $carrier['name']
            ];
        }

        $selectedCarriers = Configuration::get('SHIPPING_CALCULATOR_CARRIERS');
        $selectedCarriers = $selectedCarriers ? explode(',', $selectedCarriers) : [];

        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Settings'),
                    'icon' => 'icon-cogs',
                ],
                'input' => [
                    [
                        'type' => 'select',
                        'label' => $this->l('Select Carriers'),
                        'desc' => $this->l('Choose which carriers will be available in the calculator'),
                        'name' => 'SHIPPING_CALCULATOR_CARRIERS[]',
                        'multiple' => true,
                        'options' => [
                            'query' => $carrierOptions,
                            'id' => 'id_option',
                            'name' => 'name'
                        ],
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                    'class' => 'btn btn-default pull-right'
                ]
            ],
        ];

        $helper = new HelperForm();

        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $helper->module = $this;
        $helper->default_form_language = $this->context->language->id;
        $helper->allow_employee_form_lang = Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG', 0);

        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitShippingCalculatorModule';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false)
            . '&configure=' . $this->name
            . '&tab_module=' . $this->tab
            . '&module_name=' . $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');

        $helper->tpl_vars = [
            'fields_value' => [
                'SHIPPING_CALCULATOR_CARRIERS[]' => $selectedCarriers
            ],
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => $this->context->language->id,
        ];

        return $helper->generateForm([$fields_form]);
    }

    public function hookDisplayHeader()
    {
        $this->context->controller->addJS($this->_path.'views/js/front.js');
        $this->context->controller->addCSS($this->_path.'views/css/front.css');
    }

    public function hookDisplayProductAdditionalInfo($params)
    {
        $product = new Product($params['product']['id_product']);
        if (!Validate::isLoadedObject($product)) {
            return '';
        }

        $this->context->smarty->assign([
            'module_dir' => $this->_path,
            'product' => $product,
            'countries' => Country::getCountries($this->context->language->id, true)
        ]);

        return $this->display(__FILE__, 'views/templates/hook/calculator.tpl');
    }

    /**
     * Get allowed carriers IDs
     * @return array
     */
    public static function getAllowedCarriers()
    {
        $carriers = Configuration::get('SHIPPING_CALCULATOR_CARRIERS');
        return $carriers ? explode(',', $carriers) : [];
    }
}
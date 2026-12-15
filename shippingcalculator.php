<?php
/**
 * Calculadora de gastos de envío en la ficha de producto.
 *
 * El cliente elige país (y provincia si el país las usa) y ve, sin añadir nada
 * al carrito, cuánto le costaría el envío de ese producto con cada transportista,
 * con el plazo de entrega. Usa los rangos de peso o de precio de los transportistas
 * de PrestaShop, su comportamiento fuera de rango, el envío gratis por importe o peso
 * de la tienda, los gastos de manipulación, el coste adicional del producto y el IVA
 * del transportista.
 *
 * Compatible con PrestaShop 1.7 a 9. Sin overrides.
 *
 * @author josra
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/ShippingcalculatorUpdater.php';
require_once dirname(__FILE__) . '/classes/ShippingCalculatorEngine.php';

class ShippingCalculator extends Module
{
    /** Transportistas marcados (por id_reference, que no cambia al editar el transportista) */
    const CONF_CARRIERS = 'SHIPPINGCALC_CARRIER_REFS';

    /** Clave antigua (hasta 2.1.0): guardaba id_carrier, que cambia cada vez que se edita el transportista */
    const CONF_CARRIERS_OLD = 'SHIPPING_CALCULATOR_CARRIERS';

    /** Mostrar los transportistas de módulo (MBE, etc.) aunque su precio solo se sepa en el pedido */
    const CONF_MODULE_CARRIERS = 'SHIPPINGCALC_MODULE_CARRIERS';

    /** Título del bloque en la ficha */
    const CONF_TITLE = 'SHIPPINGCALC_TITLE';

    public function __construct()
    {
        $this->name = 'shippingcalculator';
        $this->tab = 'shipping_logistics';
        $this->version = '2.3.1';
        $this->author = 'josra';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = array(
            'min' => '1.7.0.0',
            'max' => _PS_VERSION_,
        );
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Calculadora de gastos de envío');
        $this->description = $this->l('Permite al cliente calcular en la ficha de producto los gastos de envío a su país o provincia con cada transportista, antes de añadirlo al carrito.');
        $this->confirmUninstall = $this->l('¿Seguro que quieres desinstalar la calculadora de envíos?');
    }

    public function getUpdater()
    {
        return new ShippingcalculatorUpdater($this);
    }

    /** Hooks del módulo (sin los del actualizador) */
    protected function getModuleHooks()
    {
        return array('displayProductAdditionalInfo', 'actionFrontControllerSetMedia');
    }

    public function install()
    {
        return parent::install()
            && $this->registerHook($this->getModuleHooks())
            && $this->getUpdater()->registerHooks()
            && Configuration::updateValue(self::CONF_CARRIERS, '')
            && Configuration::updateValue(self::CONF_MODULE_CARRIERS, 1)
            && Configuration::updateValue(self::CONF_TITLE, '');
    }

    public function uninstall()
    {
        $this->getUpdater()->notifyUninstall();

        foreach (array(
            self::CONF_CARRIERS,
            self::CONF_CARRIERS_OLD,
            self::CONF_MODULE_CARRIERS,
            self::CONF_TITLE,
            'SHIPPINGCALCULATOR_UPD_TS',
            'SHIPPINGCALCULATOR_UPD_INFO',
            'SHIPPINGCALCULATOR_UPD_SU',
            'SHIPPINGCALCULATOR_UPD_LT',
        ) as $key) {
            Configuration::deleteByName($key);
        }

        return parent::uninstall();
    }

    /**
     * Autorreparación: hooks que falten (por si se actualizó subiendo archivos por FTP)
     * y el hook antiguo displayHeader, que ya no se usa.
     */
    public function repairHooks()
    {
        $ok = true;
        foreach ($this->getModuleHooks() as $hook) {
            if (!$this->isRegisteredInHook($hook)) {
                $ok = $this->registerHook($hook) && $ok;
            }
        }
        foreach (array('displayHeader', 'header') as $old) {
            if (Hook::getIdByName($old) && $this->isRegisteredInHook($old)) {
                $this->unregisterHook($old);
            }
        }

        return $this->getUpdater()->registerHooks() && $ok;
    }

    /* ------------------------------------------------------------------ */
    /* Configuración                                                       */
    /* ------------------------------------------------------------------ */

    public function getContent()
    {
        $updater = $this->getUpdater();
        $output = $updater->processRequest();
        $this->repairHooks();

        if (Tools::isSubmit('submitShippingCalculatorModule')) {
            $refs = Tools::getValue('SHIPPINGCALC_CARRIERS');
            $refs = is_array($refs) ? array_values(array_unique(array_filter(array_map('intval', $refs)))) : array();
            Configuration::updateValue(self::CONF_CARRIERS, implode(',', $refs));
            Configuration::updateValue(self::CONF_MODULE_CARRIERS, (int) Tools::getValue(self::CONF_MODULE_CARRIERS));
            Configuration::updateValue(self::CONF_TITLE, trim(strip_tags((string) Tools::getValue(self::CONF_TITLE))));
            $output .= $this->displayConfirmation($this->l('Ajustes guardados.'));
        }

        $forms = $this->renderForm() . $this->renderTest();
        $info = $updater->getInfo();
        $panel = $updater->renderPanel();

        return !empty($info['update_available'])
            ? $output . $panel . $forms
            : $output . $forms . $panel;
    }

    /** URL completa de la configuración: en PS 8/9 una relativa da 404 (ruta Symfony) */
    protected function getConfigUrl($withToken = true)
    {
        $adminDir = defined('_PS_ADMIN_DIR_') ? basename(_PS_ADMIN_DIR_) . '/' : '';

        return Tools::getShopDomainSsl(true) . __PS_BASE_URI__ . $adminDir
            . 'index.php?controller=AdminModules&configure=' . $this->name
            . '&tab_module=' . $this->tab . '&module_name=' . $this->name
            . ($withToken ? '&token=' . Tools::getAdminTokenLite('AdminModules') : '');
    }

    protected function renderForm()
    {
        $carriers = Carrier::getCarriers(
            (int) $this->context->language->id,
            false,
            false,
            false,
            null,
            Carrier::ALL_CARRIERS
        );

        $options = array();
        foreach ($carriers as $carrier) {
            $ref = (int) $carrier['id_reference'] ? (int) $carrier['id_reference'] : (int) $carrier['id_carrier'];
            $label = $carrier['name'];
            if (!(int) $carrier['active']) {
                $label .= ' ' . $this->l('(desactivado)');
            }
            if (!empty($carrier['is_module'])) {
                $label .= ' ' . $this->l('(de módulo)');
            }
            $options[] = array('id_option' => $ref, 'name' => $label);
        }

        $switch = array(
            array('id' => 'on', 'value' => 1, 'label' => $this->l('Sí')),
            array('id' => 'off', 'value' => 0, 'label' => $this->l('No')),
        );

        $fields_form = array(
            'form' => array(
                'legend' => array(
                    'title' => $this->l('Ajustes'),
                    'icon' => 'icon-cogs',
                ),
                'description' => $this->l('El bloque sale en la ficha de producto (hook displayProductAdditionalInfo). El cliente elige país, y provincia si el país las usa, y ve el precio del envío de ese producto, con la combinación y la cantidad elegidas, con cada transportista que llega a ese destino. El cálculo usa los rangos y zonas de cada transportista, el envío gratis por importe o peso de Transporte > Preferencias, los gastos de manipulación, el coste adicional de envío del producto y el IVA del transportista. No tiene en cuenta lo que ya haya en el carrito ni los cupones de envío gratis.'),
                'input' => array(
                    array(
                        'type' => 'text',
                        'label' => $this->l('Título del bloque'),
                        'name' => self::CONF_TITLE,
                        'desc' => $this->l('Vacío: «Calcula los gastos de envío».'),
                        'col' => 6,
                    ),
                    array(
                        'type' => 'select',
                        'label' => $this->l('Transportistas'),
                        'desc' => $this->l('Los que pueden salir en la calculadora. Si no marcas ninguno, salen todos los que lleguen al destino. Pulsa Ctrl (Cmd en Mac) para marcar varios. Se guardan por transportista, así que no se pierden al editarlos.'),
                        'name' => 'SHIPPINGCALC_CARRIERS[]',
                        'multiple' => true,
                        'size' => max(4, min(12, count($options))),
                        'options' => array(
                            'query' => $options,
                            'id' => 'id_option',
                            'name' => 'name',
                        ),
                    ),
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Transportistas de módulo'),
                        'name' => self::CONF_MODULE_CARRIERS,
                        'is_bool' => true,
                        'values' => $switch,
                        'desc' => $this->l('Los transportistas de módulo con sus tramos de precio o peso puestos a mano (GLS, etc.) se calculan siempre con esos tramos, como en el carrito. Esto es solo para los que calculan el precio con su propio módulo (MBE, etc.), que necesitan un pedido real: si está activado salen con «Se calcula al hacer el pedido»; si no, no salen.'),
                    ),
                ),
                'submit' => array(
                    'title' => $this->l('Guardar'),
                ),
            ),
        );

        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $helper->module = $this;
        $helper->default_form_language = (int) $this->context->language->id;
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG');
        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitShippingCalculatorModule';
        $helper->currentIndex = $this->getConfigUrl(false);
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->tpl_vars = array(
            'fields_value' => array(
                'SHIPPINGCALC_CARRIERS[]' => self::getAllowedCarrierRefs(),
                self::CONF_MODULE_CARRIERS => (int) Configuration::get(self::CONF_MODULE_CARRIERS),
                self::CONF_TITLE => (string) Configuration::get(self::CONF_TITLE),
            ),
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => (int) $this->context->language->id,
        );

        return $helper->generateForm(array($fields_form));
    }

    /**
     * Prueba del cálculo: producto + destino, y por qué sale o no cada transportista.
     * Calcula como un visitante sin identificar (grupos visitante, invitado y cliente).
     */
    protected function renderTest()
    {
        $idLang = (int) $this->context->language->id;
        $values = array(
            'SC_TEST_PRODUCT' => (int) Tools::getValue('SC_TEST_PRODUCT'),
            'SC_TEST_ATTRIBUTE' => (int) Tools::getValue('SC_TEST_ATTRIBUTE'),
            'SC_TEST_QTY' => max(1, (int) Tools::getValue('SC_TEST_QTY', 1)),
            'SC_TEST_COUNTRY' => (int) Tools::getValue('SC_TEST_COUNTRY', (int) Configuration::get('PS_COUNTRY_DEFAULT')),
            'SC_TEST_STATE' => (int) Tools::getValue('SC_TEST_STATE'),
        );

        $result = '';
        if (Tools::isSubmit('submitShippingCalculatorTest')) {
            $engine = new ShippingCalculatorEngine($this, $this->context);
            try {
                $idState = $values['SC_TEST_STATE'];
                if ($idState && (int) Db::getInstance()->getValue('SELECT `id_country` FROM `' . _DB_PREFIX_ . 'state` WHERE `id_state` = ' . (int) $idState) !== $values['SC_TEST_COUNTRY']) {
                    $idState = 0;
                }
                $data = $engine->calculate($values['SC_TEST_PRODUCT'], $values['SC_TEST_ATTRIBUTE'], $values['SC_TEST_QTY'], $values['SC_TEST_COUNTRY'], $idState);
                $result = $this->renderTrace($engine->trace, $data);
            } catch (Exception $e) {
                $result = $this->displayError($e->getMessage());
                if ($engine->trace) {
                    $result .= $this->renderTrace($engine->trace, null);
                }
            }
        }

        $countries = array();
        foreach (Country::getCountries($idLang, true) as $c) {
            $countries[] = array('id' => (int) $c['id_country'], 'name' => $c['name']);
        }
        $states = array(array('id' => 0, 'name' => $this->l('— Sin provincia —')));
        $rows = Db::getInstance()->executeS('SELECT s.`id_state`, s.`name`, cl.`name` AS country FROM `' . _DB_PREFIX_ . 'state` s
            INNER JOIN `' . _DB_PREFIX_ . 'country` c ON (c.`id_country` = s.`id_country` AND c.`active` = 1 AND c.`contains_states` = 1)
            LEFT JOIN `' . _DB_PREFIX_ . 'country_lang` cl ON (cl.`id_country` = s.`id_country` AND cl.`id_lang` = ' . $idLang . ')
            WHERE s.`active` = 1 ORDER BY cl.`name`, s.`name`');
        foreach ((array) $rows as $r) {
            $states[] = array('id' => (int) $r['id_state'], 'name' => $r['country'] . ' - ' . $r['name']);
        }

        $form = array('form' => array(
            'legend' => array('title' => $this->l('Probar el cálculo'), 'icon' => 'icon-search'),
            'description' => $this->l('Calcula como lo vería un visitante en la ficha y dice, transportista por transportista, por qué sale o por qué no.'),
            'input' => array(
                array('type' => 'text', 'label' => $this->l('ID del producto'), 'name' => 'SC_TEST_PRODUCT', 'col' => 2, 'required' => true),
                array('type' => 'text', 'label' => $this->l('ID de la combinación'), 'name' => 'SC_TEST_ATTRIBUTE', 'col' => 2, 'desc' => $this->l('0: la combinación por defecto.')),
                array('type' => 'text', 'label' => $this->l('Cantidad'), 'name' => 'SC_TEST_QTY', 'col' => 2),
                array('type' => 'select', 'label' => $this->l('País'), 'name' => 'SC_TEST_COUNTRY', 'options' => array('query' => $countries, 'id' => 'id', 'name' => 'name')),
                array('type' => 'select', 'label' => $this->l('Provincia'), 'name' => 'SC_TEST_STATE', 'options' => array('query' => $states, 'id' => 'id', 'name' => 'name'), 'desc' => $this->l('Solo cuenta si es del país elegido.')),
            ),
            'submit' => array('title' => $this->l('Probar'), 'icon' => 'process-icon-refresh'),
        ));

        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->module = $this;
        $helper->default_form_language = $idLang;
        $helper->submit_action = 'submitShippingCalculatorTest';
        $helper->currentIndex = $this->getConfigUrl(false);
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->tpl_vars = array('fields_value' => $values, 'languages' => $this->context->controller->getLanguages(), 'id_language' => $idLang);

        return $helper->generateForm(array($form)) . $result;
    }

    protected function renderTrace(array $trace, $data)
    {
        $html = '<div class="panel"><div class="panel-heading"><i class="icon-list"></i> ' . $this->l('Resultado de la prueba') . '</div>';
        if ($data !== null) {
            $html .= '<p>' . Tools::safeOutput($this->l('Envío a') . ' ' . $data['country'] . ($data['state'] ? ', ' . $data['state'] : '')) . '</p>';
            if ($data['notice'] !== '') {
                $html .= '<div class="alert alert-info">' . Tools::safeOutput($data['notice']) . '</div>';
            }
        }
        $html .= '<table class="table"><thead><tr><th>' . $this->l('Transportista') . '</th><th>' . $this->l('¿Sale?') . '</th><th>' . $this->l('Motivo') . '</th></tr></thead><tbody>';
        foreach ($trace as $t) {
            if ($t['shown'] === null) {
                $html .= '<tr><td colspan="3"><strong>' . Tools::safeOutput($t['reason']) . '</strong></td></tr>';
                continue;
            }
            $html .= '<tr><td>' . Tools::safeOutput($t['name']) . '</td><td>'
                . ($t['shown'] ? '<span class="badge badge-success">' . $this->l('Sí') . '</span>' : '<span class="badge badge-danger">' . $this->l('No') . '</span>')
                . '</td><td>' . Tools::safeOutput($t['reason']) . '</td></tr>';
        }
        $html .= '</tbody></table></div>';

        return $html;
    }

    /**
     * Transportistas permitidos, por id_reference (vacío = todos).
     * Si viene de la 2.1.0 (guardaba id_carrier), los pasa a referencias una sola vez.
     *
     * @return int[]
     */
    public static function getAllowedCarrierRefs()
    {
        if (!Configuration::hasKey(self::CONF_CARRIERS) && Configuration::hasKey(self::CONF_CARRIERS_OLD)) {
            $ids = array_filter(array_map('intval', explode(',', (string) Configuration::get(self::CONF_CARRIERS_OLD))));
            $refs = array();
            if ($ids) {
                $rows = Db::getInstance()->executeS('SELECT `id_carrier`, `id_reference` FROM `' . _DB_PREFIX_ . 'carrier` WHERE `id_carrier` IN (' . implode(',', $ids) . ')');
                foreach ((array) $rows as $row) {
                    $refs[] = (int) $row['id_reference'] ? (int) $row['id_reference'] : (int) $row['id_carrier'];
                }
            }
            Configuration::updateValue(self::CONF_CARRIERS, implode(',', array_unique($refs)));
            Configuration::updateValue(self::CONF_MODULE_CARRIERS, 1);
            Configuration::deleteByName(self::CONF_CARRIERS_OLD);
        }

        $raw = (string) Configuration::get(self::CONF_CARRIERS);

        return $raw === '' ? array() : array_values(array_filter(array_map('intval', explode(',', $raw))));
    }

    /* ------------------------------------------------------------------ */
    /* Front                                                               */
    /* ------------------------------------------------------------------ */

    /** CSS y JS en todo el front: así funciona también en la vista rápida de los listados */
    public function hookActionFrontControllerSetMedia($params)
    {
        $controller = $this->context->controller;
        if (!$controller || !method_exists($controller, 'registerJavascript')) {
            return;
        }
        $controller->registerStylesheet('module-shippingcalculator', 'modules/' . $this->name . '/views/css/front.css', array('media' => 'all', 'priority' => 150));
        $controller->registerJavascript('module-shippingcalculator', 'modules/' . $this->name . '/views/js/front.js', array('position' => 'bottom', 'priority' => 150));
    }

    /** Hook antiguo (hasta 2.1.0): se desregistra solo al abrir la configuración */
    public function hookDisplayHeader($params)
    {
        return '';
    }

    public function hookDisplayProductAdditionalInfo($params)
    {
        if (empty($params['product'])) {
            return '';
        }
        $idProduct = (int) (is_object($params['product']) && !($params['product'] instanceof ArrayAccess)
            ? $params['product']->id
            : $params['product']['id_product']);
        $idAttribute = 0;
        if (!is_object($params['product']) || $params['product'] instanceof ArrayAccess) {
            $idAttribute = isset($params['product']['id_product_attribute']) ? (int) $params['product']['id_product_attribute'] : 0;
        }

        $product = new Product($idProduct, false, (int) $this->context->language->id);
        if (!Validate::isLoadedObject($product) || $product->is_virtual) {
            return '';
        }

        $countries = Country::getCountries((int) $this->context->language->id, true);
        if (!$countries) {
            return '';
        }

        $this->context->smarty->assign(array(
            'sc_url' => $this->context->link->getModuleLink($this->name, 'ajax', array(), true),
            'sc_id_product' => $idProduct,
            'sc_id_product_attribute' => $idAttribute,
            'sc_countries' => $countries,
            'sc_default_country' => $this->getDefaultCountryId($countries),
            'sc_default_state' => $this->getDefaultStateId(),
            'sc_title' => (string) Configuration::get(self::CONF_TITLE),
            'sc_uid' => 'sc' . Tools::passwdGen(6, 'NUMERIC'),
        ));

        return $this->display(__FILE__, 'views/templates/hook/calculator.tpl');
    }

    /** País que sale marcado: el de la dirección del cliente, el de la visita o el de la tienda */
    protected function getDefaultCountryId(array $countries)
    {
        $active = array();
        foreach ($countries as $c) {
            $active[(int) $c['id_country']] = true;
        }

        $candidates = array();
        $address = $this->getCustomerAddress();
        if ($address) {
            $candidates[] = (int) $address->id_country;
        }
        if (isset($this->context->country) && Validate::isLoadedObject($this->context->country)) {
            $candidates[] = (int) $this->context->country->id;
        }
        $candidates[] = (int) Configuration::get('PS_COUNTRY_DEFAULT');

        foreach ($candidates as $id) {
            if ($id && isset($active[$id])) {
                return $id;
            }
        }

        return 0;
    }

    protected function getDefaultStateId()
    {
        $address = $this->getCustomerAddress();

        return $address ? (int) $address->id_state : 0;
    }

    /** Dirección de entrega del carrito o, si no hay, la primera del cliente */
    protected function getCustomerAddress()
    {
        static $address = null;
        if ($address !== null) {
            return $address ?: false;
        }
        $address = false;
        $id = 0;
        if (isset($this->context->cart) && $this->context->cart->id_address_delivery) {
            $id = (int) $this->context->cart->id_address_delivery;
        } elseif (isset($this->context->customer) && $this->context->customer->isLogged()) {
            $id = (int) Address::getFirstCustomerAddressId((int) $this->context->customer->id);
        }
        if ($id) {
            $obj = new Address($id);
            if (Validate::isLoadedObject($obj) && !$obj->deleted) {
                $address = $obj;
            }
        }

        return $address ?: false;
    }
}

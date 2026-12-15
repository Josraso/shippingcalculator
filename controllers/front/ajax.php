<?php
/**
 * Calculadora de gastos de envío: peticiones AJAX del front (provincias y cálculo).
 *
 * @author josra
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class ShippingCalculatorAjaxModuleFrontController extends ModuleFrontController
{
    /** Cantidad máxima que se acepta en el cálculo */
    const MAX_QTY = 9999;

    public function init()
    {
        $this->ajax = true;
        parent::init();
    }

    public function initContent()
    {
        // Sin plantilla: todo se responde en displayAjax()
    }

    public function displayAjax()
    {
        try {
            switch ((string) Tools::getValue('action')) {
                case 'getStates':
                    $data = $this->getStates();
                    break;
                case 'calculateShipping':
                    $data = $this->calculateShipping();
                    break;
                default:
                    throw new Exception($this->module->l('Petición no válida: falta la acción a realizar.', 'ajax'));
            }
            $this->sendJson(array('success' => true, 'data' => $data));
        } catch (Exception $e) {
            $this->sendJson(array('success' => false, 'error' => $e->getMessage()));
        } catch (Throwable $e) {
            PrestaShopLogger::addLog('shippingcalculator: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')', 3);
            $this->sendJson(array('success' => false, 'error' => $this->module->l('No se ha podido calcular el envío por un error interno de la tienda. Está anotado en el registro de PrestaShop.', 'ajax')));
        }
    }

    protected function sendJson(array $payload)
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate');
        }
        echo json_encode($payload);
        exit;
    }

    protected function t($text)
    {
        return $this->module->l($text, 'ajax');
    }

    /* ------------------------------------------------------------------ */
    /* Provincias                                                          */
    /* ------------------------------------------------------------------ */

    protected function getStates()
    {
        $country = $this->loadCountry((int) Tools::getValue('id_country'));

        if (!$country->contains_states) {
            return array('hasStates' => false, 'states' => array());
        }

        $states = array();
        foreach ($this->getActiveStates((int) $country->id) as $state) {
            $states[] = array('id_state' => (int) $state['id_state'], 'name' => $state['name']);
        }
        usort($states, array($this, 'sortByName'));

        return array('hasStates' => !empty($states), 'states' => $states);
    }

    /** Provincias activas (en las primeras 1.7, getStatesByIdCountry no filtra por activas) */
    protected function getActiveStates($idCountry)
    {
        $active = array();
        foreach ((array) State::getStatesByIdCountry((int) $idCountry) as $state) {
            if (!isset($state['active']) || (int) $state['active']) {
                $active[] = $state;
            }
        }

        return $active;
    }

    public function sortByName($a, $b)
    {
        return strcoll(Tools::strtolower($a['name']), Tools::strtolower($b['name']));
    }

    /** @return Country */
    protected function loadCountry($idCountry)
    {
        if (!$idCountry) {
            throw new Exception($this->t('Elige un país.'));
        }
        $country = new Country($idCountry, (int) $this->context->language->id);
        if (!Validate::isLoadedObject($country) || !$country->active) {
            throw new Exception($this->t('Ese país no está disponible para envíos en esta tienda.'));
        }

        return $country;
    }

    /* ------------------------------------------------------------------ */
    /* Cálculo                                                             */
    /* ------------------------------------------------------------------ */

    protected function calculateShipping()
    {
        $idLang = (int) $this->context->language->id;
        $country = $this->loadCountry((int) Tools::getValue('id_country'));
        $idState = (int) Tools::getValue('id_state');
        $idProduct = (int) Tools::getValue('id_product');
        $idAttribute = (int) Tools::getValue('id_product_attribute');
        $qty = max(1, min(self::MAX_QTY, (int) Tools::getValue('qty', 1)));

        // Provincia: obligatoria si el país las usa y tiene alguna activa
        $state = null;
        if ($country->contains_states) {
            $states = $this->getActiveStates((int) $country->id);
            if ($states && !$idState) {
                throw new Exception($this->t('Elige la provincia: en este país el envío depende de ella.'));
            }
            if ($idState) {
                $state = new State($idState);
                if (!Validate::isLoadedObject($state) || (int) $state->id_country !== (int) $country->id || !$state->active) {
                    throw new Exception($this->t('Esa provincia no pertenece al país elegido.'));
                }
            }
        } else {
            $idState = 0;
        }

        $product = new Product($idProduct, false, $idLang);
        if (!Validate::isLoadedObject($product) || !$product->active) {
            throw new Exception($this->t('No se encuentra el producto, o no está a la venta.'));
        }
        if ($product->is_virtual) {
            return $this->result($country, $state, array(), $this->t('Este producto no necesita envío.'));
        }
        if ($idAttribute) {
            $combination = new Combination($idAttribute);
            if (!Validate::isLoadedObject($combination) || (int) $combination->id_product !== (int) $product->id) {
                $idAttribute = 0;
            }
        }
        if (!$idAttribute && $product->hasAttributes()) {
            $idAttribute = (int) Product::getDefaultAttribute((int) $product->id);
        }

        // Zona: la de la provincia si tiene, si no la del país
        $idZone = ($state && (int) $state->id_zone) ? (int) $state->id_zone : (int) $country->id_zone;
        if (!$idZone) {
            throw new Exception($this->t('Ese destino no tiene zona de envío asignada en la tienda.'));
        }

        // Peso, medidas e importe del envío de este producto con la cantidad elegida
        $unitWeight = (float) $product->weight;
        if ($idAttribute) {
            $unitWeight += (float) Db::getInstance()->getValue('SELECT `weight` FROM `' . _DB_PREFIX_ . 'product_attribute` WHERE `id_product_attribute` = ' . (int) $idAttribute);
        }
        $totalWeight = max(0, $unitWeight) * $qty;
        // Como el carrito: importe de los productos con IVA, en la moneda del cliente
        $orderTotal = (float) Product::getPriceStatic((int) $product->id, true, $idAttribute, 6, null, false, true, $qty) * $qty;
        $currency = $this->context->currency;

        // Dirección ficticia para el IVA del transportista
        $address = new Address();
        $address->id_country = (int) $country->id;
        $address->id_state = (int) $idState;

        $withTax = !Tax::excludeTaxeOption() && Product::getTaxCalculationMethod((int) $this->context->customer->id) == PS_TAX_INC;

        $options = array();
        foreach ($this->getCandidateCarriers($product, $idZone) as $row) {
            $option = $this->priceCarrier($row, $product, $idZone, $totalWeight, $orderTotal, $qty, $currency, $address, $withTax);
            if ($option !== null) {
                $options[] = $option;
            }
        }

        usort($options, array($this, 'sortOptions'));

        return $this->result($country, $state, $options, '', $withTax);
    }

    protected function result(Country $country, $state, array $options, $notice = '', $withTax = true)
    {
        return array(
            'shipping_options' => $options,
            'country' => is_array($country->name) ? reset($country->name) : $country->name,
            'state' => $state ? $state->name : '',
            'notice' => $notice,
            'tax_label' => Tax::excludeTaxeOption() ? '' : ($withTax ? $this->t('IVA incluido') : $this->t('sin IVA')),
        );
    }

    public function sortOptions($a, $b)
    {
        // Los de precio desconocido (de módulo), al final
        if ($a['price_raw'] === null || $b['price_raw'] === null) {
            return $a['price_raw'] === null ? ($b['price_raw'] === null ? 0 : 1) : -1;
        }
        if ($a['price_raw'] == $b['price_raw']) {
            return 0;
        }

        return $a['price_raw'] < $b['price_raw'] ? -1 : 1;
    }

    /**
     * Transportistas activos que llegan a la zona y sirven al grupo del cliente, limitados a los
     * marcados en el módulo, a los que tenga asignados el producto y a sus medidas y peso máximos.
     */
    protected function getCandidateCarriers(Product $product, $idZone)
    {
        $groups = $this->context->customer && $this->context->customer->id
            ? $this->context->customer->getGroups()
            : array((int) Configuration::get('PS_UNIDENTIFIED_GROUP'));
        if (!Group::isFeatureActive()) {
            $groups = null;
        }

        $carriers = Carrier::getCarriers(
            (int) $this->context->language->id,
            true,
            false,
            (int) $idZone,
            $groups,
            Carrier::ALL_CARRIERS
        );

        $allowed = ShippingCalculator::getAllowedCarrierRefs();

        // Transportistas asignados al producto (pestaña Envío de la ficha)
        $productRefs = array();
        foreach ((array) $product->getCarriers() as $pc) {
            $productRefs[] = (int) $pc['id_reference'];
        }

        $result = array();
        foreach ((array) $carriers as $row) {
            $ref = (int) $row['id_reference'] ? (int) $row['id_reference'] : (int) $row['id_carrier'];
            if ($allowed && !in_array($ref, $allowed, true)) {
                continue;
            }
            if ($productRefs && !in_array($ref, $productRefs, true)) {
                continue;
            }
            $result[] = $row;
        }

        return $result;
    }

    /**
     * Precio de un transportista, siguiendo Cart::getPackageShippingCost() del núcleo.
     *
     * @return array|null null si el transportista no puede llevarlo
     */
    protected function priceCarrier(array $row, Product $product, $idZone, $totalWeight, $orderTotal, $qty, $currency, Address $address, $withTax)
    {
        $carrier = new Carrier((int) $row['id_carrier'], (int) $this->context->language->id);
        if (!Validate::isLoadedObject($carrier) || !$carrier->active || $carrier->deleted) {
            return null;
        }

        // Medidas y peso máximos del transportista
        if (((int) $carrier->max_width > 0 && (int) $carrier->max_width < (int) $product->width)
            || ((int) $carrier->max_height > 0 && (int) $carrier->max_height < (int) $product->height)
            || ((int) $carrier->max_depth > 0 && (int) $carrier->max_depth < (int) $product->depth)
            || ((float) $carrier->max_weight > 0 && (float) $carrier->max_weight < $totalWeight)) {
            return null;
        }

        $delay = is_array($carrier->delay) ? (string) reset($carrier->delay) : (string) $carrier->delay;
        $option = array(
            'carrier_id' => (int) $carrier->id,
            'name' => (string) $carrier->name === '0' ? Configuration::get('PS_SHOP_NAME') : (string) $carrier->name,
            'delay' => $delay,
            'price' => '',
            'price_raw' => 0.0,
            'free' => false,
        );

        if ($carrier->is_free) {
            return $this->freeOption($option);
        }

        // Transportista de módulo que no usa tramos: el precio solo lo sabe su módulo, con un pedido real
        if ($carrier->is_module && $carrier->shipping_external && !$carrier->need_range) {
            return $this->moduleOption($option);
        }

        $method = $carrier->getShippingMethod();
        $idCurrency = (int) $currency->id;

        // Sin precios para esta zona: PrestaShop no lo ofrece
        if (($method == Carrier::SHIPPING_METHOD_WEIGHT && $carrier->getMaxDeliveryPriceByWeight((int) $idZone) === false)
            || ($method == Carrier::SHIPPING_METHOD_PRICE && $carrier->getMaxDeliveryPriceByPrice((int) $idZone) === false)) {
            return $this->onlyModule($carrier) ? $this->moduleOption($option) : null;
        }

        // «Desactivar el transportista» fuera de rango
        if ($carrier->range_behavior) {
            if (($method == Carrier::SHIPPING_METHOD_WEIGHT && Carrier::checkDeliveryPriceByWeight((int) $carrier->id, $totalWeight, (int) $idZone) === false)
                || ($method == Carrier::SHIPPING_METHOD_PRICE && Carrier::checkDeliveryPriceByPrice((int) $carrier->id, $orderTotal, (int) $idZone, $idCurrency) === false)) {
                return null;
            }
        }

        // Envío gratis de la tienda por importe o por peso (Transporte > Preferencias)
        $freePrice = (float) Configuration::get('PS_SHIPPING_FREE_PRICE');
        $freeWeight = (float) Configuration::get('PS_SHIPPING_FREE_WEIGHT');
        if (($freePrice > 0 && $orderTotal >= Tools::convertPrice($freePrice, $currency))
            || ($freeWeight > 0 && $totalWeight >= $freeWeight)) {
            return $this->freeOption($option);
        }

        if ($method == Carrier::SHIPPING_METHOD_WEIGHT) {
            $cost = (float) $carrier->getDeliveryPriceByWeight($totalWeight, (int) $idZone);
        } else {
            $cost = (float) $carrier->getDeliveryPriceByPrice($orderTotal, (int) $idZone, $idCurrency);
        }

        if ($carrier->shipping_handling) {
            $cost += (float) Configuration::get('PS_SHIPPING_HANDLING');
        }
        $cost += (float) $product->additional_shipping_cost * $qty;

        $cost = Tools::convertPrice($cost, $currency);

        if ($withTax && !Configuration::get('PS_ATCP_SHIPWRAP')) {
            $rate = (float) $carrier->getTaxesRate($address);
            $cost *= 1 + ($rate / 100);
        }

        $cost = Tools::ps_round($cost, $this->getPrecision());
        if ($cost <= 0) {
            return $this->freeOption($option);
        }

        $option['price_raw'] = (float) $cost;
        $option['price'] = $this->formatPrice($cost, $currency);

        return $option;
    }

    protected function freeOption(array $option)
    {
        $option['price'] = $this->t('Gratis');
        $option['price_raw'] = 0.0;
        $option['free'] = true;

        return $option;
    }

    /**
     * ¿Solo su módulo sabe el precio? (transportista de módulo con cálculo externo).
     * Los de módulo con los tramos puestos a mano (GLS, etc.) se calculan con sus tramos, como el carrito.
     */
    protected function onlyModule(Carrier $carrier)
    {
        return $carrier->is_module && $carrier->shipping_external;
    }

    /** @return array|null null si se ha elegido no mostrar los transportistas sin precio conocido */
    protected function moduleOption(array $option)
    {
        if (!Configuration::get(ShippingCalculator::CONF_MODULE_CARRIERS)) {
            return null;
        }

        $option['price'] = $this->t('Se calcula al hacer el pedido');
        $option['price_raw'] = null;

        return $option;
    }

    protected function getPrecision()
    {
        if (method_exists($this->context, 'getComputingPrecision')) {
            return (int) $this->context->getComputingPrecision();
        }

        return 2;
    }

    /** Precio con el formato de la tienda (Tools::displayPrice no existe en PS 9) */
    protected function formatPrice($amount, $currency)
    {
        if (method_exists($this->context, 'getCurrentLocale')) {
            $locale = $this->context->getCurrentLocale();
            if ($locale) {
                return $locale->formatPrice($amount, $currency->iso_code);
            }
        }
        if (method_exists('Tools', 'displayPrice')) {
            return Tools::displayPrice($amount, $currency);
        }

        return number_format($amount, 2, ',', '.') . ' ' . $currency->sign;
    }
}

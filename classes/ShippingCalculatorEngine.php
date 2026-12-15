<?php
/**
 * Cálculo de los gastos de envío de un producto a un destino, sin carrito.
 * Lo usan la ficha de producto (AJAX) y la prueba de la configuración del módulo.
 *
 * Sigue Cart::getPackageShippingCost() del núcleo, y anota en $trace por qué
 * sale o no sale cada transportista.
 *
 * @author josra
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class ShippingCalculatorEngine
{
    const MAX_QTY = 9999;

    /** @var Module */
    protected $module;

    /** @var Context */
    protected $context;

    /** @var array por transportista: nombre, resultado y motivo */
    public $trace = array();

    public function __construct(Module $module, Context $context)
    {
        $this->module = $module;
        $this->context = $context;
    }

    protected function t($text)
    {
        return $this->module->l($text, 'shippingcalculatorengine');
    }

    /** Provincias activas (en las primeras 1.7, getStatesByIdCountry no filtra por activas) */
    public static function getActiveStates($idCountry)
    {
        $active = array();
        foreach ((array) State::getStatesByIdCountry((int) $idCountry) as $state) {
            if (!isset($state['active']) || (int) $state['active']) {
                $active[] = $state;
            }
        }

        return $active;
    }

    /** @return Country */
    public function loadCountry($idCountry)
    {
        if (!$idCountry) {
            throw new Exception($this->t('Elige un país.'));
        }
        $country = new Country((int) $idCountry, (int) $this->context->language->id);
        if (!Validate::isLoadedObject($country) || !$country->active) {
            throw new Exception($this->t('Ese país no está disponible para envíos en esta tienda.'));
        }

        return $country;
    }

    /**
     * Grupos con los que se filtran los transportistas. Cliente identificado: los suyos.
     * Visitante: visitante, invitado y cliente, porque al comprar será uno de ellos.
     */
    public function getGroups()
    {
        if (!Group::isFeatureActive()) {
            return null;
        }
        if ($this->context->customer && $this->context->customer->id) {
            return $this->context->customer->getGroups();
        }

        return array_values(array_unique(array_filter(array(
            (int) Configuration::get('PS_UNIDENTIFIED_GROUP'),
            (int) Configuration::get('PS_GUEST_GROUP'),
            (int) Configuration::get('PS_CUSTOMER_GROUP'),
        ))));
    }

    /**
     * @return array datos para la ficha (shipping_options, country, state, notice, tax_label)
     */
    public function calculate($idProduct, $idAttribute, $qty, $idCountry, $idState)
    {
        $this->trace = array();
        $idLang = (int) $this->context->language->id;
        $country = $this->loadCountry($idCountry);
        $qty = max(1, min(self::MAX_QTY, (int) $qty));
        $idState = (int) $idState;

        // Provincia: obligatoria si el país las usa y tiene alguna activa
        $state = null;
        if ($country->contains_states) {
            if (self::getActiveStates((int) $country->id) && !$idState) {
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

        $product = new Product((int) $idProduct, false, $idLang);
        if (!Validate::isLoadedObject($product)) {
            throw new Exception($this->t('No se encuentra el producto.'));
        }
        if ($product->is_virtual) {
            return $this->result($country, $state, array(), $this->t('Este producto no necesita envío.'), true);
        }
        $idAttribute = (int) $idAttribute;
        if ($idAttribute) {
            $combination = new Combination($idAttribute);
            if (!Validate::isLoadedObject($combination) || (int) $combination->id_product !== (int) $product->id) {
                $idAttribute = 0;
            }
        }
        if (!$idAttribute && $product->hasAttributes()) {
            $idAttribute = (int) Product::getDefaultAttribute((int) $product->id);
        }

        // Zona: la de la provincia si tiene, si no la del país (como Address::getZoneById)
        $idZone = ($state && (int) $state->id_zone) ? (int) $state->id_zone : (int) $country->id_zone;
        if (!$idZone) {
            throw new Exception($this->t('Ese destino no tiene zona de envío asignada en la tienda.'));
        }

        // Peso e importe de este producto con la cantidad elegida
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

        $idCustomer = $this->context->customer ? (int) $this->context->customer->id : 0;
        $withTax = !Tax::excludeTaxeOption() && Product::getTaxCalculationMethod($idCustomer) == PS_TAX_INC;

        $this->trace[] = array(
            'name' => '',
            'shown' => null,
            'reason' => sprintf(
                $this->t('Zona %1$s. Peso %2$s kg. Importe del producto %3$s (con IVA).'),
                $this->zoneName($idZone),
                round($totalWeight, 3),
                $this->formatPrice($orderTotal, $currency)
            ),
        );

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

    protected function zoneName($idZone)
    {
        $name = Db::getInstance()->getValue('SELECT `name` FROM `' . _DB_PREFIX_ . 'zone` WHERE `id_zone` = ' . (int) $idZone);

        return $name ? $name . ' (' . (int) $idZone . ')' : (string) (int) $idZone;
    }

    protected function result(Country $country, $state, array $options, $notice, $withTax)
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

    protected function skip($name, $reason)
    {
        $this->trace[] = array('name' => $name, 'shown' => false, 'reason' => $reason);

        return null;
    }

    protected function carrierName($row)
    {
        return (string) $row['name'] === '0' ? (string) Configuration::get('PS_SHOP_NAME') : (string) $row['name'];
    }

    /**
     * Transportistas activos de la zona y de los grupos del cliente, limitados a los marcados
     * en el módulo y a los que tenga asignados el producto.
     */
    protected function getCandidateCarriers(Product $product, $idZone)
    {
        $idLang = (int) $this->context->language->id;
        $inZone = Carrier::getCarriers($idLang, true, false, (int) $idZone, null, Carrier::ALL_CARRIERS);
        $groups = $this->getGroups();
        $inGroups = array();
        if ($groups !== null) {
            foreach ((array) Carrier::getCarriers($idLang, true, false, (int) $idZone, $groups, Carrier::ALL_CARRIERS) as $row) {
                $inGroups[(int) $row['id_carrier']] = true;
            }
        }

        // Para la prueba: los activos que no llegan a esta zona
        $zoneIds = array();
        foreach ((array) $inZone as $row) {
            $zoneIds[(int) $row['id_carrier']] = true;
        }
        foreach ((array) Carrier::getCarriers($idLang, true, false, false, null, Carrier::ALL_CARRIERS) as $row) {
            if (!isset($zoneIds[(int) $row['id_carrier']])) {
                $this->skip($this->carrierName($row), $this->t('No tiene marcada esta zona (o la zona está desactivada).'));
            }
        }

        $allowed = ShippingCalculator::getAllowedCarrierRefs();

        // Transportistas asignados al producto (pestaña Envío de la ficha)
        $productRefs = array();
        foreach ((array) $product->getCarriers() as $pc) {
            $productRefs[] = (int) $pc['id_reference'];
        }

        $result = array();
        foreach ((array) $inZone as $row) {
            $ref = (int) $row['id_reference'] ? (int) $row['id_reference'] : (int) $row['id_carrier'];
            $name = $this->carrierName($row);
            if ($groups !== null && !isset($inGroups[(int) $row['id_carrier']])) {
                $this->skip($name, $this->t('No está asignado a ningún grupo de este cliente (pestaña Ajustes del transportista).'));
                continue;
            }
            if ($allowed && !in_array($ref, $allowed, true)) {
                $this->skip($name, $this->t('No está marcado en la configuración de la calculadora.'));
                continue;
            }
            if ($productRefs && !in_array($ref, $productRefs, true)) {
                $this->skip($name, $this->t('El producto tiene transportistas asignados y este no está entre ellos.'));
                continue;
            }
            $result[] = $row;
        }

        return $result;
    }

    /**
     * Método de cálculo: el del transportista, pero si no tiene precios de ese tipo para la zona
     * y sí del otro, el otro (hay transportistas con el tipo mal guardado, sobre todo en PS 8).
     *
     * @return int|false Carrier::SHIPPING_METHOD_WEIGHT, Carrier::SHIPPING_METHOD_PRICE o false si no tiene precios
     */
    protected function resolveMethod(Carrier $carrier, $idZone)
    {
        $method = (int) $carrier->getShippingMethod();
        $hasWeight = $carrier->getMaxDeliveryPriceByWeight((int) $idZone) !== false;
        $hasPrice = $carrier->getMaxDeliveryPriceByPrice((int) $idZone) !== false;

        if ($method == Carrier::SHIPPING_METHOD_WEIGHT && $hasWeight) {
            return Carrier::SHIPPING_METHOD_WEIGHT;
        }
        if ($method == Carrier::SHIPPING_METHOD_PRICE && $hasPrice) {
            return Carrier::SHIPPING_METHOD_PRICE;
        }
        if ($hasPrice) {
            return Carrier::SHIPPING_METHOD_PRICE;
        }
        if ($hasWeight) {
            return Carrier::SHIPPING_METHOD_WEIGHT;
        }

        return false;
    }

    /**
     * Precio de un transportista, siguiendo Cart::getPackageShippingCost() del núcleo.
     *
     * @return array|null null si el transportista no puede llevarlo
     */
    protected function priceCarrier(array $row, Product $product, $idZone, $totalWeight, $orderTotal, $qty, $currency, Address $address, $withTax)
    {
        $name = $this->carrierName($row);
        $carrier = new Carrier((int) $row['id_carrier'], (int) $this->context->language->id);
        if (!Validate::isLoadedObject($carrier) || !$carrier->active || $carrier->deleted) {
            return $this->skip($name, $this->t('Desactivado o borrado.'));
        }

        // Medidas y peso máximos del transportista
        if (((int) $carrier->max_width > 0 && (int) $carrier->max_width < (int) $product->width)
            || ((int) $carrier->max_height > 0 && (int) $carrier->max_height < (int) $product->height)
            || ((int) $carrier->max_depth > 0 && (int) $carrier->max_depth < (int) $product->depth)) {
            return $this->skip($name, $this->t('El producto supera las medidas máximas del transportista.'));
        }
        if ((float) $carrier->max_weight > 0 && (float) $carrier->max_weight < $totalWeight) {
            return $this->skip($name, $this->t('El peso supera el peso máximo del transportista.'));
        }

        $delay = is_array($carrier->delay) ? (string) reset($carrier->delay) : (string) $carrier->delay;
        $option = array(
            'carrier_id' => (int) $carrier->id,
            'name' => $name,
            'delay' => $delay,
            'price' => '',
            'price_raw' => 0.0,
            'free' => false,
        );

        if ($carrier->is_free) {
            return $this->shown($this->freeOption($option), $this->t('Transportista gratuito.'));
        }

        // Transportista de módulo que no usa tramos: el precio solo lo sabe su módulo, con un pedido real
        if ($carrier->is_module && $carrier->shipping_external && !$carrier->need_range) {
            return $this->moduleOption($option, $name, $this->t('Su módulo calcula el precio sin tramos.'));
        }

        $method = $this->resolveMethod($carrier, $idZone);
        $idCurrency = (int) $currency->id;
        if ($method === false) {
            if ($carrier->is_module && $carrier->shipping_external) {
                return $this->moduleOption($option, $name, $this->t('Sin tramos de precio para esta zona; lo calcula su módulo.'));
            }

            return $this->skip($name, $this->t('No tiene precios puestos para esta zona (ni por peso ni por importe).'));
        }
        $methodLabel = $method == Carrier::SHIPPING_METHOD_WEIGHT ? $this->t('por peso') : $this->t('por importe');

        // «Desactivar el transportista» fuera de rango
        if ($carrier->range_behavior) {
            if (($method == Carrier::SHIPPING_METHOD_WEIGHT && Carrier::checkDeliveryPriceByWeight((int) $carrier->id, $totalWeight, (int) $idZone) === false)
                || ($method == Carrier::SHIPPING_METHOD_PRICE && Carrier::checkDeliveryPriceByPrice((int) $carrier->id, $orderTotal, (int) $idZone, $idCurrency) === false)) {
                return $this->skip($name, sprintf($this->t('Calcula %s y este pedido queda fuera de sus tramos («Desactivar el transportista» fuera de rango).'), $methodLabel));
            }
        }

        // Envío gratis de la tienda por importe o por peso (Transporte > Preferencias)
        $freePrice = (float) Configuration::get('PS_SHIPPING_FREE_PRICE');
        $freeWeight = (float) Configuration::get('PS_SHIPPING_FREE_WEIGHT');
        if (($freePrice > 0 && $orderTotal >= Tools::convertPrice($freePrice, $currency))
            || ($freeWeight > 0 && $totalWeight >= $freeWeight)) {
            return $this->shown($this->freeOption($option), $this->t('Envío gratis de la tienda por importe o peso.'));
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
            return $this->shown($this->freeOption($option), sprintf($this->t('Calcula %s; su tramo cuesta 0.'), $methodLabel));
        }

        $option['price_raw'] = (float) $cost;
        $option['price'] = $this->formatPrice($cost, $currency);

        return $this->shown($option, sprintf($this->t('Calcula %s.'), $methodLabel));
    }

    protected function shown(array $option, $reason)
    {
        $this->trace[] = array('name' => $option['name'], 'shown' => true, 'reason' => $reason . ' ' . $option['price']);

        return $option;
    }

    protected function freeOption(array $option)
    {
        $option['price'] = $this->t('Gratis');
        $option['price_raw'] = 0.0;
        $option['free'] = true;

        return $option;
    }

    /** @return array|null null si se ha elegido no mostrar los transportistas sin precio conocido */
    protected function moduleOption(array $option, $name, $reason)
    {
        if (!Configuration::get(ShippingCalculator::CONF_MODULE_CARRIERS)) {
            return $this->skip($name, $reason . ' ' . $this->t('Está desactivada la opción «Transportistas de módulo».'));
        }

        $option['price'] = $this->t('Se calcula al hacer el pedido');
        $option['price_raw'] = null;

        return $this->shown($option, $reason);
    }

    protected function getPrecision()
    {
        if (method_exists($this->context, 'getComputingPrecision')) {
            return (int) $this->context->getComputingPrecision();
        }

        return 2;
    }

    /** Precio con el formato de la tienda (Tools::displayPrice no existe en PS 9) */
    public function formatPrice($amount, $currency)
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

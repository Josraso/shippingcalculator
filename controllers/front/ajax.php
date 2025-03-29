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
 * @date      2025-03-03 14:41:51
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class ShippingCalculatorAjaxModuleFrontController extends ModuleFrontController
{
    public function initContent()
    {
        parent::initContent();

        header('Content-Type: application/json');

        try {
            $action = Tools::getValue('action');

            if (!$action) {
                throw new Exception('Action not specified');
            }

            switch ($action) {
                case 'getStates':
                    $response = $this->getStates();
                    break;
                case 'calculateShipping':
                    $response = $this->calculateShipping();
                    break;
                default:
                    throw new Exception('Invalid action');
            }

            die(json_encode([
                'success' => true,
                'data' => $response
            ]));

        } catch (Exception $e) {
            die(json_encode([
                'success' => false,
                'error' => $e->getMessage()
            ]));
        }
    }

    protected function getStates()
    {
        $id_country = (int)Tools::getValue('id_country');
        
        if (!$id_country) {
            throw new Exception('Country ID is required');
        }

        // Verificar la configuración del país
        $country = new Country($id_country);
        if (!Validate::isLoadedObject($country)) {
            throw new Exception('Invalid country');
        }

        // Si el país no está configurado para mostrar estados, devolver que no tiene
        if (!$country->contains_states) {
            return [
                'hasStates' => false,
                'states' => [],
                'requireState' => false
            ];
        }

        // Solo obtener estados si el país está configurado para mostrarlos
        $states = State::getStatesByIdCountry($id_country);
        
        return [
            'hasStates' => !empty($states),
            'states' => $states,
            'requireState' => (!empty($states) && $country->contains_states)
        ];
    }

    protected function calculateShipping()
    {
        $id_country = (int)Tools::getValue('id_country');
        $id_state = (int)Tools::getValue('id_state');
        $id_product = (int)Tools::getValue('id_product');

        if (!$id_country || !$id_product) {
            throw new Exception('Missing required parameters');
        }

        // Verificar la configuración del país
        $country = new Country($id_country);
        if (!Validate::isLoadedObject($country)) {
            throw new Exception('Invalid country');
        }

        // Solo verificar estado si el país está configurado para usarlos
        if ($country->contains_states) {
            $states = State::getStatesByIdCountry($id_country);
            if (!empty($states) && !$id_state) {
                throw new Exception('State/Province is required for this country');
            }
        }

        $product = new Product($id_product);
        if (!Validate::isLoadedObject($product)) {
            throw new Exception('Invalid product');
        }

        // Obtener la zona según el país y estado si corresponde
        $id_zone = $this->getZoneByCountryAndState($id_country, $id_state);
        if (!$id_zone) {
            throw new Exception('No shipping zone found for this destination');
        }

        // Obtener todos los transportistas que sirven a esta zona
        $carriers = $this->getCarriersForZone($id_zone);
        if (empty($carriers)) {
            throw new Exception('No carriers available for this zone');
        }

        $shipping_options = [];

        foreach ($carriers as $carrier) {
            try {
                $carrier_obj = new Carrier($carrier['id_carrier']);
                if (!Validate::isLoadedObject($carrier_obj) || !$carrier_obj->active || $carrier_obj->deleted) {
                    continue;
                }

                // Verificar si el transportista está activo para el rango actual
                if (!$this->isCarrierAvailableForRange($carrier_obj, $product)) {
                    continue;
                }

                // Si es transportista gratuito
                if ($carrier['is_free'] || $carrier_obj->is_free) {
                    $shipping_options[] = [
                        'carrier_id' => (int)$carrier['id_carrier'],
                        'name' => $carrier['name'],
                        'delay' => $carrier['delay'],
                        'price' => 'Free',
                        'price_raw' => 0
                    ];
                    continue;
                }

                $shipping_cost = $this->calculateCarrierCost(
                    $carrier_obj,
                    $product,
                    $id_country,
                    $id_state,
                    $id_zone
                );

                if ($shipping_cost !== false && $shipping_cost >= 0) {
                    $shipping_options[] = [
                        'carrier_id' => (int)$carrier['id_carrier'],
                        'name' => $carrier['name'],
                        'delay' => $carrier['delay'],
                        'price' => ($shipping_cost == 0) ? 'Free' : Tools::displayPrice($shipping_cost),
                        'price_raw' => (float)$shipping_cost
                    ];
                }
            } catch (Exception $e) {
                PrestaShopLogger::addLog(
                    'ShippingCalculator - Error with carrier ' . $carrier['id_carrier'] . ': ' . $e->getMessage(),
                    3
                );
                continue;
            }
        }

        if (empty($shipping_options)) {
            throw new Exception('No shipping options available for this destination and product');
        }

        // Ordenar por precio
        usort($shipping_options, function($a, $b) {
            return $a['price_raw'] <=> $b['price_raw'];
        });

        return [
            'shipping_options' => $shipping_options,
            'country' => Country::getNameById($this->context->language->id, $id_country),
            'state' => $id_state ? State::getNameById($id_state) : '',
            'product_weight' => $product->weight
        ];
    }

    private function isCarrierAvailableForRange($carrier, $product)
    {
        // Verificar si el transportista está eliminado o inactivo
        if ($carrier->deleted || !$carrier->active) {
            return false;
        }

        // Verificar el peso máximo si está configurado
        if ($carrier->max_weight > 0 && $product->weight > $carrier->max_weight) {
            return false;
        }

        // Verificar rangos según el tipo de rango configurado
        $range_table = $carrier->getRangeTable();
        if ($range_table == 'range_weight') {
            return $this->isInWeightRange($carrier->id, $product->weight);
        } elseif ($range_table == 'range_price') {
            return $this->isInPriceRange($carrier->id, $product->price);
        }

        return true;
    }

    private function getZoneByCountryAndState($id_country, $id_state)
    {
        // Si hay estado configurado, intentar obtener su zona primero
        if ($id_state) {
            $state_zone = Db::getInstance()->getValue('
                SELECT id_zone
                FROM ' . _DB_PREFIX_ . 'state
                WHERE id_state = ' . (int)$id_state
            );
            
            if ($state_zone) {
                return (int)$state_zone;
            }
        }

        // Si no hay estado o no tiene zona configurada, usar la zona del país
        return (int)Db::getInstance()->getValue('
            SELECT id_zone
            FROM ' . _DB_PREFIX_ . 'country
            WHERE id_country = ' . (int)$id_country
        );
    }

    private function getCarriersForZone($id_zone)
    {
        $allowedCarriers = ShippingCalculator::getAllowedCarriers();
        $carrierCondition = '';
        
        if (!empty($allowedCarriers)) {
            $carrierCondition = ' AND c.id_carrier IN (' . implode(',', array_map('intval', $allowedCarriers)) . ')';
        }

        return Db::getInstance()->executeS('
            SELECT DISTINCT 
                c.*, 
                cl.delay,
                c.is_free,
                c.shipping_handling
            FROM ' . _DB_PREFIX_ . 'carrier c
            LEFT JOIN ' . _DB_PREFIX_ . 'carrier_lang cl ON (
                c.id_carrier = cl.id_carrier 
                AND cl.id_lang = ' . (int)$this->context->language->id . '
            )
            INNER JOIN ' . _DB_PREFIX_ . 'carrier_zone cz ON (
                c.id_carrier = cz.id_carrier 
                AND cz.id_zone = ' . (int)$id_zone . '
            )
            WHERE c.deleted = 0 
            AND c.active = 1' . 
            $carrierCondition . '
            ORDER BY c.position ASC'
        );
    }

    private function isInWeightRange($id_carrier, $weight)
    {
        $ranges = Db::getInstance()->executeS('
            SELECT delimiter1, delimiter2
            FROM ' . _DB_PREFIX_ . 'range_weight
            WHERE id_carrier = ' . (int)$id_carrier . '
            ORDER BY delimiter1 ASC'
        );

        if (empty($ranges)) {
            return true; // Si no hay rangos de peso, se considera válido
        }

        foreach ($ranges as $range) {
            if ($weight >= $range['delimiter1'] && $weight <= $range['delimiter2']) {
                return true;
            }
        }

        return false;
    }

    private function isInPriceRange($id_carrier, $price)
    {
        $ranges = Db::getInstance()->executeS('
            SELECT delimiter1, delimiter2
            FROM ' . _DB_PREFIX_ . 'range_price
            WHERE id_carrier = ' . (int)$id_carrier . '
            ORDER BY delimiter1 ASC'
        );

        if (empty($ranges)) {
            return true; // Si no hay rangos de precio, se considera válido
        }

        foreach ($ranges as $range) {
            if ($price >= $range['delimiter1'] && $price <= $range['delimiter2']) {
                return true;
            }
        }

        return false;
    }

    private function calculateCarrierCost($carrier, $product, $id_country, $id_state, $id_zone)
    {
        $shipping_cost = false;

        // Primero intentar por peso si el transportista usa rangos de peso
        if ($carrier->getRangeTable() == 'range_weight') {
            $shipping_cost = $this->getDeliveryCostByWeight(
                $carrier->id,
                $product->weight,
                $id_zone
            );
        }

        // Solo intentar por precio si no se encontró coste por peso
        if ($shipping_cost === false) {
            $shipping_cost = $this->getDeliveryCostByPrice(
                $carrier->id,
                $product->price,
                $id_zone
            );
        }

        if ($shipping_cost === false || $shipping_cost < 0) {
            return false;
        }

        // Aplicar costes de manipulación si corresponde
        if ($carrier->shipping_handling) {
            $shipping_cost += (float)Configuration::get('PS_SHIPPING_HANDLING');
        }

        // Aplicar impuestos
        $address = new Address();
        $address->id_country = $id_country;
        $address->id_state = $id_state;
        
        $tax_calculator = $carrier->getTaxCalculator($address);
        if ($tax_calculator) {
            $shipping_cost = $tax_calculator->addTaxes($shipping_cost);
        }

        return Tools::ps_round($shipping_cost, 2);
    }
 
    private function getDeliveryCostByWeight($id_carrier, $weight, $id_zone)
    {
        return (float)Db::getInstance()->getValue('
            SELECT d.price
            FROM ' . _DB_PREFIX_ . 'delivery d
            INNER JOIN ' . _DB_PREFIX_ . 'range_weight w ON (
                d.id_range_weight = w.id_range_weight
                AND d.id_carrier = ' . (int)$id_carrier . '
            )
            WHERE d.id_zone = ' . (int)$id_zone . '
            AND ' . (float)$weight . ' >= w.delimiter1
            AND ' . (float)$weight . ' <= w.delimiter2
            AND d.id_carrier = ' . (int)$id_carrier
        );
    }

    private function getDeliveryCostByPrice($id_carrier, $price, $id_zone)
    {
        return (float)Db::getInstance()->getValue('
            SELECT d.price
            FROM ' . _DB_PREFIX_ . 'delivery d
            INNER JOIN ' . _DB_PREFIX_ . 'range_price p ON (
                d.id_range_price = p.id_range_price
                AND d.id_carrier = ' . (int)$id_carrier . '
            )
            WHERE d.id_zone = ' . (int)$id_zone . '
            AND ' . (float)$price . ' >= p.delimiter1
            AND ' . (float)$price . ' <= p.delimiter2
            AND d.id_carrier = ' . (int)$id_carrier
        );
    }
}
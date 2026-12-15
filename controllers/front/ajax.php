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
    /* Provincias y cálculo                                                */
    /* ------------------------------------------------------------------ */

    protected function engine()
    {
        return new ShippingCalculatorEngine($this->module, $this->context);
    }

    protected function getStates()
    {
        $country = $this->engine()->loadCountry((int) Tools::getValue('id_country'));

        if (!$country->contains_states) {
            return array('hasStates' => false, 'states' => array());
        }

        $states = array();
        foreach (ShippingCalculatorEngine::getActiveStates((int) $country->id) as $state) {
            $states[] = array('id_state' => (int) $state['id_state'], 'name' => $state['name']);
        }
        usort($states, array($this, 'sortByName'));

        return array('hasStates' => !empty($states), 'states' => $states);
    }

    public function sortByName($a, $b)
    {
        return strcoll(Tools::strtolower($a['name']), Tools::strtolower($b['name']));
    }

    protected function calculateShipping()
    {
        $idProduct = (int) Tools::getValue('id_product');
        $product = new Product($idProduct);
        if (!Validate::isLoadedObject($product) || !$product->active) {
            throw new Exception($this->t('No se encuentra el producto, o no está a la venta.'));
        }

        return $this->engine()->calculate(
            $idProduct,
            (int) Tools::getValue('id_product_attribute'),
            (int) Tools::getValue('qty', 1),
            (int) Tools::getValue('id_country'),
            (int) Tools::getValue('id_state')
        );
    }
}

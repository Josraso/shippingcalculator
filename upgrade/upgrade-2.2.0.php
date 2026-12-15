<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 2.2.0: hook actionFrontControllerSetMedia en lugar de displayHeader, transportistas guardados
 * por referencia (se pasan solos desde la clave antigua) y actualizador.
 */
function upgrade_module_2_2_0($module)
{
    ShippingCalculator::getAllowedCarrierRefs();

    return $module->repairHooks();
}

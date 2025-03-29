{*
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
* @version   1.0.0
*}

<div id="shipping-calculator">
    <h3>{l s='Calculate Shipping' mod='shippingcalculator'}</h3>
    
    <form id="shipping-calculator-form" data-url="{$link->getModuleLink('shippingcalculator', 'ajax')}">
        <input type="hidden" name="id_product" value="{$product->id}">
        
        <div class="form-group">
            <label for="shipping-country">{l s='Country' mod='shippingcalculator'}</label>
            <select name="id_country" id="shipping-country" class="form-control" required>
                <option value="">{l s='Select a country' mod='shippingcalculator'}</option>
                {foreach from=$countries item=country}
                    <option value="{$country.id_country}">{$country.name}</option>
                {/foreach}
            </select>
        </div>

        <div id="shipping-state-container" class="form-group" style="display: none;">
            <label for="shipping-state">{l s='State/Province' mod='shippingcalculator'}</label>
            <select name="id_state" id="shipping-state" class="form-control" 
                    data-placeholder="{l s='Select a state' mod='shippingcalculator'}">
            </select>
        </div>

        <button type="submit" class="btn btn-primary">
            {l s='Calculate' mod='shippingcalculator'}
        </button>
    </form>

    <div class="shipping-calculator-loading">
        <i class="material-icons">cached</i> {l s='Calculating...' mod='shippingcalculator'}
    </div>

    <div class="shipping-calculator-error"></div>

    <div id="shipping-calculator-results" 
         data-title="{l s='Shipping Options' mod='shippingcalculator'}"
         data-destination="{l s='Destination' mod='shippingcalculator'}"
         data-carrier="{l s='Carrier' mod='shippingcalculator'}"
         data-delivery="{l s='Delivery Time' mod='shippingcalculator'}"
         data-cost="{l s='Cost' mod='shippingcalculator'}"
         data-no-carriers="{l s='No shipping carriers available for this destination.' mod='shippingcalculator'}">
    </div>
</div>
{**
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

<div class="shipping-calculator-container">
    <h3 class="h3">{l s='Calculate Shipping Cost' mod='shippingcalculator'}</h3>
    
    <div class="shipping-calculator-form">
        <div class="form-group">
            <label for="shipping_country">{l s='Country' mod='shippingcalculator'}</label>
            <select name="shipping_country" id="shipping_country" class="form-control">
                <option value="">{l s='Select a country' mod='shippingcalculator'}</option>
                {foreach from=$countries item=country}
                    <option value="{$country.id_country}">
                        {$country.name}
                    </option>
                {/foreach}
            </select>
        </div>

        <div id="shipping_state_container" class="form-group" style="display: none;">
            <label for="shipping_state">{l s='State/Province' mod='shippingcalculator'}</label>
            <select name="shipping_state" id="shipping_state" class="form-control"></select>
        </div>

        <div class="shipping-calculator-actions">
            <button type="button" class="btn btn-primary calculate-shipping">
                {l s='Calculate' mod='shippingcalculator'}
            </button>
        </div>
    </div>

    <div id="shipping-calculator-error" class="alert alert-danger" style="display: none;"></div>
    
    <div id="shipping-calculator-results" class="shipping-calculator-results" style="display: none;">
        <div class="shipping-costs-list"></div>
    </div>
</div>
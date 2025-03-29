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
 * @category  Module
 * @package   ShippingCalculator
 *}

{if isset($shipping_calculator_enabled) && $shipping_calculator_enabled}
    <div class="shipping-calculator-container">
        <h3 class="h3">{l s='Calculate Shipping Cost' mod='shippingcalculator'}</h3>
        
        <div class="shipping-calculator-form">
            <div class="form-group">
                <label for="postcode">{l s='Postal Code' mod='shippingcalculator'}</label>
                <input type="text" 
                       id="postcode" 
                       name="postcode" 
                       class="form-control" 
                       value="{if isset($delivery_postcode)}{$delivery_postcode|escape:'html':'UTF-8'}{/if}"
                       required>
            </div>

            <div class="form-group">
                <label for="id_country">{l s='Country' mod='shippingcalculator'}</label>
                <select name="id_country" 
                        id="id_country" 
                        class="form-control" 
                        required>
                    <option value="">{l s='Select a country' mod='shippingcalculator'}</option>
                    {if isset($countries) && $countries}
                        {foreach from=$countries item=country}
                            <option value="{$country.id_country|intval}"
                                {if isset($delivery_country) && $delivery_country == $country.id_country}selected="selected"{/if}>
                                {$country.name|escape:'html':'UTF-8'}
                            </option>
                        {/foreach}
                    {/if}
                </select>
            </div>

            <div class="form-group" id="states-container" style="display: none;">
                <label for="id_state">{l s='State' mod='shippingcalculator'}</label>
                <select name="id_state" 
                        id="id_state" 
                        class="form-control"
                        data-placeholder="{l s='Select a state' mod='shippingcalculator'}">
                    <option value="">{l s='Select a state' mod='shippingcalculator'}</option>
                    {if isset($states) && $states}
                        {foreach from=$states item=state}
                            <option value="{$state.id_state|intval}"
                                {if isset($delivery_state) && $delivery_state == $state.id_state}selected="selected"{/if}>
                                {$state.name|escape:'html':'UTF-8'}
                            </option>
                        {/foreach}
                    {/if}
                </select>
            </div>

            <div class="shipping-calculator-results">
                <div id="shipping-calculator-error" class="alert alert-danger" style="display: none;"></div>
                <div id="shipping-calculator-success" class="alert alert-success" style="display: none;">
                    {l s='Estimated shipping cost:' mod='shippingcalculator'} 
                    <span class="shipping-cost"></span>
                </div>
            </div>

            <div class="shipping-calculator-actions">
                <button type="button" 
                        class="btn btn-primary calculate-shipping"
                        onclick="calculateShipping()">
                    {l s='Calculate' mod='shippingcalculator'}
                </button>
            </div>
        </div>

        {* Información adicional o notas *}
        <div class="shipping-calculator-notes">
            <p class="small">
                {l s='* Shipping costs are estimated and may vary based on final destination and package details.' mod='shippingcalculator'}
            </p>
        </div>
    </div>

    {* Estilos específicos para el calculador *}
    <style>
        .shipping-calculator-container {
            margin: 20px 0;
            padding: 15px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        .shipping-calculator-form .form-group {
            margin-bottom: 15px;
        }
        .shipping-calculator-results {
            margin: 15px 0;
        }
        .shipping-calculator-notes {
            margin-top: 15px;
            color: #666;
        }
        .shipping-calculator-actions {
            margin-top: 20px;
        }
        .alert {
            padding: 10px;
            margin-bottom: 15px;
            border: 1px solid transparent;
            border-radius: 4px;
        }
        .alert-danger {
            color: #721c24;
            background-color: #f8d7da;
            border-color: #f5c6cb;
        }
        .alert-success {
            color: #155724;
            background-color: #d4edda;
            border-color: #c3e6cb;
        }
    </style>
{/if}
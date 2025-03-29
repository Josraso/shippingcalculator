<div id="shipping-calculator" class="shipping-calculator">
    <h3>{l s='Calculate Shipping Cost' mod='shippingcalculator'}</h3>
    
    <div class="shipping-calculator-form">
        <div class="form-group">
            <label for="shipping_country">{l s='Country' mod='shippingcalculator'}</label>
            <select name="shipping_country" id="shipping_country" class="form-control">
                <option value="">{l s='Select a country' mod='shippingcalculator'}</option>
                {foreach from=$countries item=country}
                    <option value="{$country.id_country}">{$country.name}</option>
                {/foreach}
            </select>
        </div>

        <div id="shipping_state_container" class="form-group" style="display: none;">
            <label for="shipping_state">{l s='State/Province' mod='shippingcalculator'}</label>
            <select name="shipping_state" id="shipping_state" class="form-control">
                <option value="">{l s='Select a state' mod='shippingcalculator'}</option>
            </select>
        </div>

        <button type="button" class="calculate-shipping btn btn-primary">
            {l s='Calculate' mod='shippingcalculator'}
        </button>
    </div>

    <div id="shipping-calculator-error" class="alert alert-danger" style="display: none;"></div>

    <div id="shipping-calculator-results" style="display: none;">
        <div class="shipping-costs-list"></div>
    </div>
</div>

<script type="text/javascript">
    var shippingCalculatorUrl = '{$shippingCalculatorUrl|escape:'javascript'}';
    var currentProductId = {$current_product_id|intval};
</script>
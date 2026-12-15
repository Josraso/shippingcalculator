{*
* Calculadora de gastos de envío en la ficha de producto.
*
* @author josra
*}
<div class="shipping-calculator js-shipping-calculator"
     data-url="{$sc_url|escape:'html':'UTF-8'}"
     data-id-product="{$sc_id_product|intval}"
     data-id-product-attribute="{$sc_id_product_attribute|intval}"
     data-default-state="{$sc_default_state|intval}"
     data-txt-carrier="{l s='Transportista' mod='shippingcalculator'}"
     data-txt-delay="{l s='Plazo de entrega' mod='shippingcalculator'}"
     data-txt-cost="{l s='Precio' mod='shippingcalculator'}"
     data-txt-destination="{l s='Envío a' mod='shippingcalculator'}"
     data-txt-units="{l s='unidades' mod='shippingcalculator'}"
     data-txt-none="{l s='No hay ningún transportista que lleve este producto a ese destino.' mod='shippingcalculator'}"
     data-txt-state="{l s='Elige una provincia' mod='shippingcalculator'}"
     data-txt-error="{l s='No se ha podido conectar con la tienda para calcular el envío. Inténtalo de nuevo en unos segundos.' mod='shippingcalculator'}"
     data-txt-note="{l s='Precio orientativo para este producto solo. El definitivo se ve en el carrito, con todo lo que compres y tu dirección.' mod='shippingcalculator'}">
    <p class="shipping-calculator__title h6">
        {if $sc_title}{$sc_title|escape:'html':'UTF-8'}{else}{l s='Calcula los gastos de envío' mod='shippingcalculator'}{/if}
    </p>

    <form class="shipping-calculator__form" novalidate>
        <div class="shipping-calculator__fields">
            <div class="form-group shipping-calculator__country">
                <label for="{$sc_uid|escape:'html':'UTF-8'}-country">{l s='País' mod='shippingcalculator'}</label>
                <select name="id_country" id="{$sc_uid|escape:'html':'UTF-8'}-country" class="form-control form-control-select js-sc-country">
                    <option value="">{l s='Elige un país' mod='shippingcalculator'}</option>
                    {foreach from=$sc_countries item=country}
                        <option value="{$country.id_country|intval}"{if $country.id_country == $sc_default_country} selected{/if}>{$country.name|escape:'html':'UTF-8'}</option>
                    {/foreach}
                </select>
            </div>

            <div class="form-group shipping-calculator__state js-sc-state-wrap" style="display:none">
                <label for="{$sc_uid|escape:'html':'UTF-8'}-state">{l s='Provincia' mod='shippingcalculator'}</label>
                <select name="id_state" id="{$sc_uid|escape:'html':'UTF-8'}-state" class="form-control form-control-select js-sc-state"></select>
            </div>
        </div>

        <button type="submit" class="btn btn-primary shipping-calculator__button js-sc-submit">
            {l s='Calcular envío' mod='shippingcalculator'}
        </button>
    </form>

    <div class="shipping-calculator__loading js-sc-loading" aria-live="polite">
        <span class="shipping-calculator__spinner"></span> {l s='Calculando…' mod='shippingcalculator'}
    </div>
    <div class="shipping-calculator__error alert alert-danger js-sc-error" role="alert"></div>
    <div class="shipping-calculator__results js-sc-results" aria-live="polite"></div>
</div>

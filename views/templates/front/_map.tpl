<div class="jpz-store__map{if $jpz_has_main} mt-4{else} jpz-store__map--panel{/if}" data-jpz-store-map="{$jpz_store.map_embed_url}">
  <p class="small mb-2">
    {l s='The map is provided by Google Maps: it is loaded only if you ask for it, and Google may set its own cookies.' d='Modules.Jpzstores.Shop'}
  </p>
  <button type="button" class="btn btn-outline-secondary btn-sm" data-jpz-store-map-button>
    {l s='Show map' d='Modules.Jpzstores.Shop'}
  </button>
</div>

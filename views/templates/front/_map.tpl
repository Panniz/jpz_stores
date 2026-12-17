<div class="jpz-store__map{if $jpz_has_main} mt-4{/if}">
  <a href="{$jpz_store.directions_url}" target="_blank" rel="noopener" class="jpz-store__map-link d-block">
    <picture>
      {if $jpz_store.map.webp}<source type="image/webp" srcset="{$jpz_store.map.webp}">{/if}
      <img class="img-fluid rounded w-100" src="{$jpz_store.map.png}" width="{$jpz_store.map.width}" height="{$jpz_store.map.height}"
        alt="{l s='Map: where to find %store%' sprintf=['%store%' => $jpz_store.name] d='Modules.Jpzstores.Shop'}" loading="lazy">
    </picture>
    <span class="jpz-store__map-cta">{l s='Open in Google Maps' d='Modules.Jpzstores.Shop'}</span>
  </a>
  <p class="jpz-store__map-credits small text-muted mt-1 mb-0">
    &copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">{l s='OpenStreetMap contributors' d='Modules.Jpzstores.Shop'}</a>
  </p>
</div>

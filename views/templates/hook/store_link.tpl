<a class="jpz-store-link btn btn-outline-primary btn-sm" href="{$jpz_store_url}">
  {if $jpz_store_name}
    {l s='Discover %store%' sprintf=['%store%' => $jpz_store_name] d='Modules.Jpzstores.Shop'}
  {else}
    {l s='Discover the store' d='Modules.Jpzstores.Shop'}
  {/if}
</a>

{extends file='page.tpl'}

{block name='page_title'}{$jpz_store.title}{/block}

{block name='page_content'}
  {$store = $jpz_store.store}
  <div class="jpz-store" id="jpz-store-{$jpz_store.id_store}">
    {if $jpz_store_preview}
      <div class="alert alert-warning" role="status">
        {l s='Preview: this page is not published yet.' d='Modules.Jpzstores.Shop'}
      </div>
    {/if}

    {* Senza foto né testo la colonna principale sarebbe vuota: la scheda e la mappa si affiancano. *}
    {$jpz_has_main = $jpz_store.photos || $jpz_store.content}
    <div class="row g-4 g-lg-5">
      {if $jpz_has_main}
      <div class="col-lg-7">
        {if $jpz_store.photos}
          {$cover = $jpz_store.photos[0]}
          <figure class="jpz-store__cover mb-4">
            <picture>
              {if $cover.large_webp}
                <source type="image/webp" srcset="{$cover.small_webp} {$cover.small_width}w, {$cover.large_webp} {$cover.width}w" sizes="(min-width: 992px) 58vw, 100vw">
              {/if}
              <img class="img-fluid rounded w-100" src="{$cover.large}" srcset="{$cover.small} {$cover.small_width}w, {$cover.large} {$cover.width}w" sizes="(min-width: 992px) 58vw, 100vw"
                width="{$cover.width}" height="{$cover.height}" alt="{$cover.legend}" fetchpriority="high">
            </picture>
          </figure>
        {/if}

        {if $jpz_store.content}
          <div class="jpz-store__content rich-text mb-4">
            {$jpz_store.content nofilter}
          </div>
        {/if}

        {if $jpz_store.photos|count > 1}
          <section class="jpz-store__gallery mb-4" aria-labelledby="jpz-store-gallery-title">
            <h2 id="jpz-store-gallery-title" class="h5">{l s='Inside the store' d='Modules.Jpzstores.Shop'}</h2>
            <div class="row g-2">
              {foreach $jpz_store.photos as $photo}
                {if !$photo@first}
                  <figure class="col-6 col-md-4 m-0">
                    <a href="{if $photo.large_webp}{$photo.large_webp}{else}{$photo.large}{/if}" target="_blank" rel="noopener">
                      <picture>
                        {if $photo.small_webp}<source type="image/webp" srcset="{$photo.small_webp}">{/if}
                        <img class="img-fluid rounded jpz-store__thumb" src="{$photo.small}" width="{$photo.small_width}" height="{$photo.small_height}"
                          alt="{$photo.legend}" loading="lazy">
                      </picture>
                    </a>
                  </figure>
                {/if}
              {/foreach}
            </div>
          </section>
        {/if}
      </div>
      {/if}

      <aside class="{if $jpz_has_main}col-lg-5{elseif $jpz_store.map}col-lg-6{else}col-lg-6 mx-auto{/if}">
        <div class="jpz-store__card card">
          <div class="card-body">
            <h2 class="h5">{l s='Address and contacts' d='Modules.Jpzstores.Shop'}</h2>
            <address class="mb-3">
              <strong>{$jpz_store.name}</strong><br>
              {$store.address.formatted nofilter}
            </address>

            <ul class="list-unstyled jpz-store__contacts">
              {if $store.phone}
                <li><i class="material-icons" aria-hidden="true">&#xE0B0;</i>
                  {if $jpz_store.phone_href}<a href="{$jpz_store.phone_href}">{$store.phone}</a>{else}{$store.phone}{/if}
                </li>
              {/if}
              {if $store.email}
                <li><i class="material-icons" aria-hidden="true">&#xE0BE;</i> <a href="mailto:{$store.email}">{$store.email}</a></li>
              {/if}
            </ul>

            <div class="d-flex flex-wrap gap-2 mb-4">
              <a class="btn btn-primary" href="{$jpz_store.directions_url}" target="_blank" rel="noopener">
                {l s='Get directions' d='Modules.Jpzstores.Shop'}
              </a>
              {if $jpz_store.google_business_url}
                <a class="btn btn-outline-primary" href="{$jpz_store.google_business_url}" target="_blank" rel="noopener">
                  {l s='Reviews on Google' d='Modules.Jpzstores.Shop'}
                </a>
              {/if}
            </div>

            <h2 class="h5">{l s='Opening hours' d='Modules.Jpzstores.Shop'}</h2>
            <table class="table table-sm jpz-store__hours mb-0">
              <tbody>
                {foreach $jpz_store.hours as $day}
                  <tr{if $day.today} class="jpz-store__today"{/if}>
                    <th scope="row">{$day.day}{if $day.today} <span class="visually-hidden">({l s='today' d='Modules.Jpzstores.Shop'})</span>{/if}</th>
                    <td>
                      {if $day.closed}
                        {l s='Closed' d='Modules.Jpzstores.Shop'}
                      {else}
                        {foreach $day.hours as $range}{$range}{if !$range@last}<br>{/if}{/foreach}
                      {/if}
                    </td>
                  </tr>
                {/foreach}
              </tbody>
            </table>
            {if $store.note}
              <p class="small text-muted mt-2 mb-0">{$store.note}</p>
            {/if}
          </div>
        </div>

        {if $jpz_has_main && $jpz_store.map}
          {include file='module:jpz_stores/views/templates/front/_map.tpl'}
        {/if}
      </aside>

      {if !$jpz_has_main && $jpz_store.map}
        <div class="col-lg-6">
          {include file='module:jpz_stores/views/templates/front/_map.tpl'}
        </div>
      {/if}
    </div>

    {if $jpz_store.brands}
      <section class="jpz-store__brands mt-5" aria-labelledby="jpz-store-brands-title">
        <h2 id="jpz-store-brands-title" class="h5">{l s='Brands you will find in store' d='Modules.Jpzstores.Shop'}</h2>
        <ul class="list-inline jpz-store__brand-list">
          {foreach $jpz_store.brands as $brand}
            <li class="list-inline-item"><a href="{$brand.url}">{$brand.name}</a></li>
          {/foreach}
        </ul>
      </section>
    {/if}

    {if $jpz_store.other_stores}
      <section class="jpz-store__others mt-5" aria-labelledby="jpz-store-others-title">
        <h2 id="jpz-store-others-title" class="h5">{l s='Our other stores' d='Modules.Jpzstores.Shop'}</h2>
        <ul class="list-unstyled d-flex flex-wrap gap-3">
          {foreach $jpz_store.other_stores as $other}
            <li><a class="btn btn-outline-primary" href="{$other.url}">{$other.name}</a></li>
          {/foreach}
          <li><a class="btn btn-link" href="{$jpz_stores_index_url}">{l s='All stores' d='Modules.Jpzstores.Shop'}</a></li>
        </ul>
      </section>
    {/if}
  </div>

  <script type="application/ld+json">{$jpz_store.schema nofilter}</script>
{/block}

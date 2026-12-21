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

    {*
      Griglia a due colonne da desktop: a sinistra presentazione, mappa, brand e
      foto; a destra la scheda con contatti e orari, che resta visibile
      scorrendo. Da mobile la scheda viene subito dopo la presentazione.
    *}
    {$jpz_has_intro = $jpz_store.photos || $jpz_store.content}
    <div class="jpz-store__layout{if !$jpz_has_intro} jpz-store__layout--no-intro{/if}">
      {if $jpz_has_intro}
        <div class="jpz-store__intro">
          {if $jpz_store.photos}
            {$cover = $jpz_store.photos[0]}
            <figure class="jpz-store__cover">
              <picture>
                {if $cover.large_webp}
                  <source type="image/webp" srcset="{$cover.small_webp} {$cover.small_width}w, {$cover.large_webp} {$cover.width}w" sizes="(min-width: 992px) 58vw, 100vw">
                {/if}
                <img class="jpz-store__cover-img" src="{$cover.large}" srcset="{$cover.small} {$cover.small_width}w, {$cover.large} {$cover.width}w" sizes="(min-width: 992px) 58vw, 100vw"
                  width="{$cover.width}" height="{$cover.height}" alt="{$cover.legend}" fetchpriority="high">
              </picture>
            </figure>
          {/if}

          {if $jpz_store.content}
            <div class="jpz-store__content rich-text">
              {$jpz_store.content nofilter}
            </div>
          {/if}
        </div>
      {/if}

      <aside class="jpz-store__aside">
        <div class="jpz-store__card">
          <h2 class="jpz-store__heading h5">{l s='Address and contacts' d='Modules.Jpzstores.Shop'}</h2>
          <address class="jpz-store__address">
            <strong>{$jpz_store.name}</strong><br>
            {$store.address.formatted nofilter}
          </address>

          <ul class="jpz-store__contacts">
            {if $store.phone}
              <li><i class="material-icons" aria-hidden="true">&#xE0B0;</i>
                {if $jpz_store.phone_href}<a href="{$jpz_store.phone_href}">{$store.phone}</a>{else}{$store.phone}{/if}
              </li>
            {/if}
            {if $store.email}
              <li><i class="material-icons" aria-hidden="true">&#xE0BE;</i> <a href="mailto:{$store.email}">{$store.email}</a></li>
            {/if}
          </ul>

          <div class="jpz-store__actions">
            <a class="btn btn-primary" href="{$jpz_store.directions_url}" target="_blank" rel="noopener">
              {l s='Get directions' d='Modules.Jpzstores.Shop'}
            </a>
            {if $jpz_store.google_business_url}
              <a class="btn btn-outline-primary" href="{$jpz_store.google_business_url}" target="_blank" rel="noopener">
                {l s='Reviews on Google' d='Modules.Jpzstores.Shop'}
              </a>
            {/if}
          </div>

          <h2 class="jpz-store__heading h5">{l s='Opening hours' d='Modules.Jpzstores.Shop'}</h2>
          <table class="jpz-store__hours">
            <tbody>
              {foreach $jpz_store.hours as $day}
                <tr{if $day.today} class="jpz-store__today"{/if}>
                  <th scope="row">{$day.day}{if $day.today} <span class="visually-hidden">({l s='today' d='Modules.Jpzstores.Shop'})</span>{/if}</th>
                  <td>
                    {if $day.closed}
                      {l s='Closed' d='Modules.Jpzstores.Shop'}
                    {else}
                      {foreach $day.hours as $range}<span class="jpz-store__range">{$range}</span>{/foreach}
                    {/if}
                  </td>
                </tr>
              {/foreach}
            </tbody>
          </table>
          {if $store.note}
            <p class="jpz-store__note">{$store.note}</p>
          {/if}
        </div>
      </aside>

      <div class="jpz-store__main">
        {if $jpz_store.map}
          {include file='module:jpz_stores/views/templates/front/_map.tpl'}
        {/if}

        {if $jpz_store.brands}
          <section class="jpz-store__brands" aria-labelledby="jpz-store-brands-title">
            <h2 id="jpz-store-brands-title" class="jpz-store__heading h5">{l s='Brands you will find in store' d='Modules.Jpzstores.Shop'}</h2>
            <ul class="jpz-store__chips">
              {foreach $jpz_store.brands as $brand}
                <li><a class="jpz-store__chip" href="{$brand.url}">{$brand.name}</a></li>
              {/foreach}
            </ul>
          </section>
        {/if}

        {if $jpz_store.photos|count > 1}
          <section class="jpz-store__gallery" aria-labelledby="jpz-store-gallery-title">
            <h2 id="jpz-store-gallery-title" class="jpz-store__heading h5">{l s='Inside the store' d='Modules.Jpzstores.Shop'}</h2>
            <div class="jpz-store__thumbs">
              {foreach $jpz_store.photos as $photo}
                {if !$photo@first}
                  <figure class="jpz-store__thumb-item">
                    <a href="{if $photo.large_webp}{$photo.large_webp}{else}{$photo.large}{/if}" target="_blank" rel="noopener">
                      <picture>
                        {if $photo.small_webp}<source type="image/webp" srcset="{$photo.small_webp}">{/if}
                        <img class="jpz-store__thumb" src="{$photo.small}" width="{$photo.small_width}" height="{$photo.small_height}"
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
    </div>

    {if $jpz_store.other_stores}
      <section class="jpz-store__others" aria-labelledby="jpz-store-others-title">
        <h2 id="jpz-store-others-title" class="jpz-store__heading h5">{l s='Our other stores' d='Modules.Jpzstores.Shop'}</h2>
        <ul class="jpz-store__others-list">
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

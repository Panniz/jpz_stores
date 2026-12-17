<section class="jpz-stores-home my-5" aria-labelledby="jpz-stores-home-title">
  <div class="container">
    <h2 id="jpz-stores-home-title" class="h3 text-center mb-4">{l s='Our stores' d='Modules.Jpzstores.Shop'}</h2>
    <div class="row g-4 justify-content-center">
      {foreach $jpz_stores_cards as $card}
        <div class="col-12 col-md-4">
          <a class="jpz-stores-home__card d-block text-reset text-decoration-none" href="{$card.url}">
            {if $card.photo}
              <picture>
                {if $card.photo.small_webp}<source type="image/webp" srcset="{$card.photo.small_webp}">{/if}
                <img class="img-fluid rounded mb-2 jpz-stores-home__photo" src="{$card.photo.small}" width="{$card.photo.small_width}" height="{$card.photo.small_height}"
                  alt="{$card.photo.legend}" loading="lazy">
              </picture>
            {/if}
            <span class="d-block h5 mb-1">{$card.name}</span>
            <span class="d-block small text-muted">{$card.address}, {$card.city}</span>
          </a>
        </div>
      {/foreach}
    </div>
  </div>
</section>

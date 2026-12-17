<?php

declare(strict_types=1);

namespace Jpz\Stores\Form;

use Jpz\Stores\Image\StorePhotoStorage;
use Jpz\Stores\Routing\StorePageRoutes;
use PrestaShopBundle\Form\Admin\Type\FormattedTextareaType;
use PrestaShopBundle\Form\Admin\Type\SwitchType;
use PrestaShopBundle\Form\Admin\Type\TranslatableType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\All;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Component\Validator\Constraints\Url;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Modulo di modifica della pagina di un negozio.
 */
final class StorePageType extends AbstractType
{
    public function __construct(private readonly ManufacturerChoiceProvider $manufacturers)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('active', SwitchType::class, [
                'label' => 'Pagina pubblicata',
                'required' => false,
                'help' => 'Spenta, la pagina risponde 404 ai visitatori e non è nella sitemap; si vede solo con il link di anteprima.',
            ])
            ->add('slug', TranslatableType::class, [
                'label' => 'Indirizzo della pagina',
                'type' => TextType::class,
                'options' => [
                    'constraints' => [
                        new NotBlank(),
                        new Length(max: 128),
                        new Regex(
                            pattern: '/^' . StorePageRoutes::SLUG_PATTERN . '$/',
                            message: 'Solo lettere minuscole senza accenti, numeri e trattini (es. san-dona-di-piave).',
                        ),
                    ],
                ],
                'help' => 'Ultima parte dell\'URL, es. "jesolo" per /it/negozi/jesolo. Cambiarlo dopo la pubblicazione fa perdere il posizionamento.',
            ])
            ->add('title', TranslatableType::class, [
                'label' => 'Titolo della pagina (H1)',
                'type' => TextType::class,
                'required' => false,
                'options' => ['required' => false, 'constraints' => [new Length(max: 255)]],
                'help' => 'Es. "Negozio di scarpe a Jesolo". Vuoto: il nome del negozio.',
            ])
            ->add('meta_title', TranslatableType::class, [
                'label' => 'Meta title',
                'type' => TextType::class,
                'required' => false,
                'options' => ['required' => false, 'constraints' => [new Length(max: 255)]],
                'help' => 'Titolo nei risultati di Google, meglio sotto i 60 caratteri. Vuoto: il titolo della pagina.',
            ])
            ->add('meta_description', TranslatableType::class, [
                'label' => 'Meta description',
                'type' => TextareaType::class,
                'required' => false,
                'options' => ['required' => false, 'constraints' => [new Length(max: 512)], 'attr' => ['rows' => 3]],
                'help' => 'Testo sotto il titolo nei risultati di Google, circa 150 caratteri.',
            ])
            ->add('content', TranslatableType::class, [
                'label' => 'Testo della pagina',
                'type' => FormattedTextareaType::class,
                'required' => false,
                'options' => ['required' => false],
                'help' => 'Presentazione del negozio: cosa si trova, per chi, come arrivare, parcheggio. Indirizzo, orari e telefono si aggiungono da soli.',
            ])
            ->add('google_business_url', UrlType::class, [
                'label' => 'Link alla scheda Google Business',
                'required' => false,
                'default_protocol' => 'https',
                'constraints' => [new Url(protocols: ['https']), new Length(max: 255)],
                'help' => 'Il link "Condividi" della scheda su Google Maps. Usato per il pulsante delle recensioni e nei dati strutturati (sameAs).',
            ])
            ->add('manufacturers', ChoiceType::class, [
                'label' => 'Brand trattati in negozio',
                'choices' => $this->manufacturers->getChoices(),
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'help' => 'Ogni brand rimanda alla sua pagina sul sito.',
            ])
            ->add('photos', CollectionType::class, [
                'label' => false,
                'entry_type' => StorePhotoType::class,
                'entry_options' => ['label' => false],
                'allow_add' => false,
                'allow_delete' => false,
            ])
            ->add('new_photos', FileType::class, [
                'label' => 'Aggiungi foto',
                'multiple' => true,
                'required' => false,
                'attr' => ['accept' => implode(',', StorePhotoStorage::MIME_TYPES)],
                'constraints' => [new All([
                    new Image(
                        maxSize: StorePhotoStorage::MAX_SIZE,
                        mimeTypes: StorePhotoStorage::MIME_TYPES,
                        mimeTypesMessage: 'Formato non valido: sono consentiti JPG, PNG e WebP.',
                        minWidth: StorePhotoStorage::MIN_SIDE,
                        minHeight: StorePhotoStorage::MIN_SIDE,
                    ),
                ])],
                'help' => 'Foto vere del negozio (vetrina, interno, insegna). Vengono ridimensionate e ripulite dai dati GPS del telefono.',
            ]);
    }
}

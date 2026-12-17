<?php

declare(strict_types=1);

namespace Jpz\Stores\Form;

use PrestaShopBundle\Form\Admin\Type\TranslatableType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\PositiveOrZero;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Una foto già caricata: didascalia per lingua, ordine, eliminazione.
 */
final class StorePhotoType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('id_photo', HiddenType::class)
            ->add('legend', TranslatableType::class, [
                'label' => 'Descrizione della foto (testo alternativo)',
                'type' => TextType::class,
                'required' => false,
                'options' => [
                    'required' => false,
                    'constraints' => [new Length(max: 255)],
                ],
                'help' => 'Cosa si vede, per chi non vede l\'immagine e per Google. Es. "Vetrina del negozio di Jesolo in via...".',
            ])
            ->add('position', IntegerType::class, [
                'label' => 'Ordine',
                'constraints' => [new PositiveOrZero()],
                'help' => 'La foto con il numero più basso è quella principale.',
            ])
            ->add('delete', CheckboxType::class, [
                'label' => 'Elimina questa foto',
                'required' => false,
            ]);
    }
}

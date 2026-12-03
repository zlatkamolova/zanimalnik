<?php

namespace App\Form;

use App\Certificate\CertificateDesign;
use App\Certificate\CertificateLegal;
use App\Certificate\CertificateOrientation;
use App\Entity\Certificate;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The form of the "Бюро за удостоверения": the two texts, the solemn text of the institution, the design and the orientation of the sheet.
 * The texts are checked by App\Certificate\CertificateIssuer, not here, so there is one set of rules.
 * Labels come from translations/buro.bg.yaml.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class CertificateType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'form.name', 'trim' => false, 'attr' => ['maxlength' => Certificate::NAME_MAX, 'autocomplete' => 'off']])
            ->add('action', TextareaType::class, ['label' => 'form.action', 'trim' => false, 'attr' => ['maxlength' => Certificate::ACTION_MAX, 'rows' => 3]])
            ->add('legal', ChoiceType::class, [
                'label' => 'form.legal',
                'expanded' => true,
                'choices' => array_combine(
                    [...array_map(static fn (CertificateLegal $legal) => $legal->nameKey(), CertificateLegal::cases()), 'form.legal_none'],
                    [...array_map(static fn (CertificateLegal $legal) => $legal->value, CertificateLegal::cases()), CertificateLegal::NONE],
                ),
            ])
            ->add('design', ChoiceType::class, [
                'label' => 'form.design',
                'expanded' => true,
                'choices' => array_combine(
                    array_map(static fn (CertificateDesign $design) => $design->nameKey(), CertificateDesign::cases()),
                    array_map(static fn (CertificateDesign $design) => $design->value, CertificateDesign::cases()),
                ),
            ])
            ->add('orientation', ChoiceType::class, [
                'label' => 'form.orientation',
                'expanded' => true,
                'choices' => array_combine(
                    array_map(static fn (CertificateOrientation $orientation) => $orientation->nameKey(), CertificateOrientation::cases()),
                    array_map(static fn (CertificateOrientation $orientation) => $orientation->value, CertificateOrientation::cases()),
                ),
            ])
            // honeypot: people never see it, bots fill it in
            ->add('website', TextType::class, ['required' => false, 'label' => 'form.trap', 'attr' => ['tabindex' => '-1', 'autocomplete' => 'off']])
            // when the form was loaded (see App\Wall\FormStamp)
            ->add('ts', HiddenType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'buro']);
    }
}

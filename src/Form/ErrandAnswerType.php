<?php

namespace App\Form;

use App\Entity\ErrandAnswer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The form under an errand: what the person found and, if they wish, a signature.
 * The texts are checked by App\Errand\ErrandService, not here, so the form and the API have one set of rules.
 * Labels come from translations/zaraka.bg.yaml.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class ErrandAnswerType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('answer', TextareaType::class, ['label' => 'form.answer', 'trim' => false, 'attr' => ['maxlength' => ErrandAnswer::ANSWER_MAX, 'rows' => 3, 'placeholder' => 'form.hint']])
            ->add('name', TextType::class, ['label' => 'form.name', 'required' => false, 'trim' => false, 'attr' => ['maxlength' => ErrandAnswer::NAME_MAX, 'placeholder' => 'anonymous', 'autocomplete' => 'off']])
            // honeypot: people never see it, bots fill it in
            ->add('website', TextType::class, ['required' => false, 'label' => 'form.trap', 'attr' => ['tabindex' => '-1', 'autocomplete' => 'off']])
            // when the form was loaded (see App\Wall\FormStamp)
            ->add('ts', HiddenType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'zaraka']);
    }

    public function getBlockPrefix(): string
    {
        return 'errand';
    }
}

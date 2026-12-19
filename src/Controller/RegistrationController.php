<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\RegistrationType;
use App\Tarot\DailyCard;
use App\Tarot\GuestPass;
use App\Tarot\Readings;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final class RegistrationController extends AbstractController
{
    #[Route(['bg' => '/registratsiya', 'en' => '/en/register'], name: 'app_register', methods: ['GET', 'POST'])]
    #[Route(['bg' => '/karta-na-denya/registratsiya', 'en' => '/en/card-of-the-day/register'], name: 'app_tarot_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        EntityManagerInterface $em,
        UserPasswordHasherInterface $hasher,
        Security $security,
        Readings $readings,
        TranslatorInterface $translator,
        #[Autowire('%env(TAROT_SECRET)%')] string $secret,
        #[Target('registration.limiter')] RateLimiterFactoryInterface $limiter,
    ): Response {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_journal');
        }

        $back = SecurityController::localPath($request->query->getString('kam'));
        // Only this explicit registration path receives the scoped guest cookie.
        $guest = null;
        $options = [];
        $day = DailyCard::today();
        if ('app_tarot_register' === $request->attributes->get('_route')) {
            $browser = GuestPass::cookie($request);
            if (!$browser || !$readings->guestsReady()) {
                return $this->redirectToRoute('app_tarot_question');
            }
            $guest = new GuestPass($browser, (string) $request->getClientIp(), $day, $secret);
            $reading = $readings->find($guest, $day);
            if (!$reading || $reading['busy']) {
                return $this->redirectToRoute('app_tarot_question');
            }
            $options['csrf_token_id'] = 'save-reading-'.$day.'-'.bin2hex($guest->browser);
            $back = null;
        }
        $user = new User();
        $form = $this->createForm(RegistrationType::class, $user, $options);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ('' !== (string) $form->get('website')->getData()) {
                // a bot filled in the hidden field: pretend everything went well
                return $this->redirectToRoute('app_user_login');
            }

            // no e-mail confirmation, so at least slow down mass sign-ups from one address
            if (!$limiter->create((string) $request->getClientIp())->consume()->isAccepted()) {
                $form->addError(new FormError($translator->trans('Твърде много регистрации от това място. Опитай пак след един час.')));
            } else {
                $user->setPassword($hasher->hashPassword($user, $form->get('plainPassword')->getData()));
                $em->persist($user);
                $em->flush();

                $saved = $guest && $readings->transfer($guest, $user->getId(), $day);
                $security->login($user, 'form_login', 'main');
                if ($guest) {
                    $this->addFlash('success', $saved
                        ? 'Профилът е създаден. Въпросът и тълкуването са запазени.'
                        : 'Профилът е създаден, но гостуващият въпрос вече не е наличен.');

                    return $this->redirectToRoute('app_journal_questions');
                }

                $this->addFlash('success', 'Профилът е създаден. Това е твоят дневник.');

                return $this->redirect($back ?? $this->generateUrl('app_journal'));
            }
        }

        return $this->render('account/register.html.twig', ['form' => $form, 'back' => $back, 'saveReading' => null !== $guest]);
    }
}

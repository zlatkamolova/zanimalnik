<?php

namespace App\Tests\Functional;

use App\Certificate\CertificateStatus;
use App\Entity\Certificate;
use App\Entity\User;
use App\Tests\Support\WebDatabaseTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** The admin page of the certificates: the advice of the check, and "Скрий" / "Покажи" by hand. */
final class AdminCertificateTest extends WebDatabaseTestCase
{
    private const PAGE = '/admin/certificates';

    /** @param ?CertificateStatus $advice what the check answered, if it has */
    private function certificate(string $name, ?CertificateStatus $advice = null, ?string $reason = null, bool $hidden = false): Certificate
    {
        $this->em->persist($certificate = new Certificate($name, 'Действие на '.$name.'.', new \DateTimeImmutable('2026-12-02 10:00')));
        $certificate->setIsHidden($hidden);
        $this->em->flush();
        if ($advice) {
            $this->em->getRepository(Certificate::class)->applyVerdict($certificate->getId(), $advice, $reason, new \DateTimeImmutable('2026-12-03 03:00'));
            $this->em->refresh($certificate);
        }

        return $certificate;
    }

    private function loginAdmin(): void
    {
        $this->client->loginUser($this->createUser('admin@example.com', [User::ROLE_ADMIN]));
    }

    /** @return list<string> */
    private function names(Crawler $crawler): array
    {
        return $crawler->filter('tbody td strong')->each(static fn (Crawler $name) => $name->text());
    }

    private function row(Crawler $crawler, Certificate $certificate): Crawler
    {
        return $crawler->filter('tbody tr')->reduce(static fn (Crawler $row) => str_contains($row->text(), $certificate->getName()));
    }

    private function press(Crawler $crawler, Certificate $certificate, string $button): void
    {
        $this->client->submit($this->row($crawler, $certificate)->selectButton($button)->form());
    }

    private function reload(Certificate $certificate): Certificate
    {
        $this->em->clear();

        return $this->em->find(Certificate::class, $certificate->getId());
    }

    public function testOnlyTheAdministratorGetsIn(): void
    {
        $this->client->request('GET', self::PAGE);
        self::assertResponseRedirects('/admin/login');
        $this->client->request('POST', self::PAGE.'/hide');
        self::assertResponseRedirects('/admin/login');

        $this->client->loginUser($this->createUser('visitor@example.com', []));
        $this->client->request('GET', self::PAGE);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', self::PAGE.'/hide');
        self::assertResponseStatusCodeSame(403);
    }

    public function testTheListOpensOnWhatTheCheckPointsAt(): void
    {
        $this->certificate('Непроверен');
        $this->certificate('Без забележки', CertificateStatus::Approved);
        $this->certificate('За скриване', CertificateStatus::Rejected, 'обида към назован човек');
        $this->certificate('Съмнителен', CertificateStatus::Unsure, 'не е ясно дали е шега');
        $this->certificate('Вече скрит', CertificateStatus::Rejected, 'реклама', hidden: true);
        $this->loginAdmin();

        $crawler = $this->client->request('GET', self::PAGE);
        self::assertResponseIsSuccessful();
        // what the check advises to hide or doubts, and is still public
        self::assertSame(['Съмнителен', 'За скриване'], $this->names($crawler));
        self::assertSelectorTextContains('tbody', 'обида към назован човек');
        self::assertSelectorTextContains('tbody', 'не е ясно дали е шега');
        self::assertSelectorTextContains('tbody', 'препоръка: да се скрие');
        self::assertSelectorTextContains('.nav-pills .active', 'За преглед (2)');

        $lists = [
            'rejected' => ['За скриване'],
            'unsure' => ['Съмнителен'],
            'pending' => ['Непроверен'],
            'approved' => ['Без забележки'],
            'hidden' => ['Вече скрит'],
            'all' => ['Вече скрит', 'Съмнителен', 'За скриване', 'Без забележки', 'Непроверен'],
            'nonsense' => ['Съмнителен', 'За скриване'],
        ];
        foreach ($lists as $filter => $expected) {
            self::assertSame($expected, $this->names($this->client->request('GET', self::PAGE.'?status='.$filter)), $filter);
        }
    }

    public function testHidingAndShowingByHand(): void
    {
        $certificate = $this->certificate('За скриване', CertificateStatus::Rejected, 'обида');
        $other = $this->certificate('Съмнителен', CertificateStatus::Unsure);
        $this->loginAdmin();

        // public until the administrator says otherwise, whatever the check advised
        $this->client->request('GET', '/u/'.$certificate->getId());
        self::assertSelectorTextContains('.cert-name', 'За скриване');

        $crawler = $this->client->request('GET', self::PAGE);
        self::assertSelectorTextContains('tbody', 'публично');
        $this->press($crawler, $certificate, 'Скрий');
        self::assertResponseRedirects();
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Удостоверение № '.$certificate->getNumber().': скрито.');
        // it left the list of what needs a look
        self::assertSame(['Съмнителен'], $this->names($crawler));

        $certificate = $this->reload($certificate);
        self::assertTrue($certificate->isHidden());
        // the advice of the check and its reason stay as they were
        self::assertSame(CertificateStatus::Rejected, $certificate->getStatus());
        self::assertSame('обида', $certificate->getVerdictReason());
        self::assertFalse($this->em->find(Certificate::class, $other->getId())->isHidden());

        // gone from its page, its files, the register and the sitemap
        $this->client->request('GET', '/u/'.$certificate->getId());
        self::assertSelectorNotExists('.cert-name');
        $this->client->request('GET', '/u/'.$certificate->getId().'/kartinka.png');
        self::assertResponseStatusCodeSame(404);
        $crawler = $this->client->request('GET', '/udostoverenia/registar');
        self::assertSame(['Съмнителен'], $crawler->filter('.cert-entry-name')->each(static fn (Crawler $name) => $name->text()));
        $this->client->request('GET', '/sitemap.xml');
        self::assertStringNotContainsString('/u/'.$certificate->getId().'<', (string) $this->client->getResponse()->getContent());

        // ... while the owner still has it
        $this->client->request('GET', '/udostoverenie/'.$certificate->getId().'/'.$certificate->getSecret());
        self::assertSelectorTextContains('.cert-name', 'За скриване');

        // and back again
        $crawler = $this->client->request('GET', self::PAGE.'?status=hidden');
        self::assertSame(['Покажи'], $this->row($crawler, $certificate)->filter('button')->each(static fn (Crawler $button) => $button->text()));
        $this->press($crawler, $certificate, 'Покажи');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Удостоверение № '.$certificate->getNumber().': показва се отново.');
        self::assertFalse($this->reload($certificate)->isHidden());
        $this->client->request('GET', '/u/'.$certificate->getId());
        self::assertSelectorTextContains('.cert-name', 'За скриване');
    }

    public function testACertificateCanBeHiddenBeforeTheCheckHasSeenIt(): void
    {
        $certificate = $this->certificate('Непроверен');
        $this->loginAdmin();

        $this->press($this->client->request('GET', self::PAGE.'?status=pending'), $certificate, 'Скрий');

        self::assertTrue($this->reload($certificate)->isHidden());
    }

    public function testHidingNeedsTheFormOfThePage(): void
    {
        $certificate = $this->certificate('Съмнителен', CertificateStatus::Unsure);
        $this->loginAdmin();

        $this->client->request('POST', self::PAGE.'/hide', ['id' => $certificate->getId(), 'hide' => 1, '_token' => 'made-up']);
        self::assertResponseRedirects();
        self::assertFalse($this->reload($certificate)->isHidden());
    }
}

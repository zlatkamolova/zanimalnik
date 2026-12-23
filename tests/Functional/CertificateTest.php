<?php

namespace App\Tests\Functional;

use App\Certificate\CertificateDesign;
use App\Certificate\CertificateImage;
use App\Certificate\CertificateLayout;
use App\Certificate\CertificateLegal;
use App\Certificate\CertificateOrientation;
use App\Certificate\CertificateOrnament;
use App\Certificate\CertificateStatus;
use App\Entity\Certificate;
use App\Tests\Support\WebDatabaseTestCase;
use App\Wall\FormStamp;
use chillerlan\QRCode\QRCode;
use Symfony\Component\DomCrawler\Crawler;

/** "Бюро за удостоверения": issuing without an account, the owner's page, the files, the public page (at once) and the register. */
final class CertificateTest extends WebDatabaseTestCase
{
    private const FORM = '/udostoverenia';
    private const ORIGIN = ['HTTP_ORIGIN' => 'http://localhost'];
    private const BUREAU_TEXT = 'Под този номер в регистъра няма вписване.';
    private const LEGAL = 'на основание чл. 1, ал. 1 от Правилника за вярата в хората';

    /**
     * Fills in the form and sends it, as if it had been open for $openFor seconds.
     *
     * @param array<string, string> $values
     */
    private function submit(array $values = [], int $openFor = 10): Crawler
    {
        $form = $this->client->request('GET', self::FORM)->filter('form[name="certificate"]')->form();
        $form->setValues($values + [
            'certificate[name]' => 'Пазителя на третия етаж',
            'certificate[action]' => 'Гледа през прозореца една минута.',
            'certificate[ts]' => static::getContainer()->get(FormStamp::class)->create(time() - $openFor),
        ]);

        return $this->client->submit($form, [], self::ORIGIN);
    }

    /** @return array{int, int} width and height of the picture in the last response */
    private function pictureSize(): array
    {
        return \array_slice((array) getimagesizefromstring((string) $this->client->getResponse()->getContent()), 0, 2);
    }

    /** @param ?CertificateStatus $advice what the check answered, if it has */
    private function certificate(
        string $name = 'Мила',
        string $action = 'Полива фикуса.',
        bool $hidden = false,
        ?CertificateStatus $advice = null,
        CertificateDesign $design = CertificateDesign::DEFAULT,
        ?CertificateLegal $legal = CertificateLegal::DEFAULT,
        CertificateOrientation $orientation = CertificateOrientation::DEFAULT,
    ): Certificate {
        $certificate = new Certificate($name, $action, new \DateTimeImmutable('2026-12-02 10:00'), $design, $legal, $orientation);
        $certificate->setIsHidden($hidden);
        $this->em->persist($certificate);
        $this->em->flush();
        if ($advice) {
            $this->em->getRepository(Certificate::class)->applyVerdict($certificate->getId(), $advice, 'причина', new \DateTimeImmutable('2026-12-03 03:00'));
            $this->em->refresh($certificate);
        }

        return $certificate;
    }

    private function certificateCount(): int
    {
        return $this->em->getRepository(Certificate::class)->count([]);
    }

    private function privateUrl(Certificate $certificate, string $file = ''): string
    {
        return '/udostoverenie/'.$certificate->getId().'/'.$certificate->getSecret().$file;
    }

    public function testACertificateIsIssuedWithoutAnAccount(): void
    {
        $this->submit(['certificate[name]' => "  Пазителя на\tтретия етаж "]);

        $certificate = $this->em->getRepository(Certificate::class)->findOneBy([]);
        self::assertNotNull($certificate);
        self::assertResponseRedirects($this->privateUrl($certificate), 303);
        self::assertSame('Пазителя на третия етаж', $certificate->getName());
        self::assertSame(CertificateStatus::Pending, $certificate->getStatus());
        self::assertFalse($certificate->isHidden());
        self::assertMatchesRegularExpression('/^[a-f0-9]{40}$/', $certificate->getSecret());
        self::assertNull($certificate->getCheckedAt());

        // the owner's page: the certificate, both files, and nothing for search engines or caches
        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.flash', 'Удостоверението е издадено и вписано в регистъра.');
        self::assertSelectorTextContains('.cert-legal', self::LEGAL);
        self::assertSame('/u/'.$certificate->getId(), $crawler->filter('.cert-note a')->attr('href'));
        self::assertSelectorTextContains('.cert-number', '№ '.$certificate->getNumber());
        self::assertSelectorTextContains('.cert-name', 'Пазителя на третия етаж');
        self::assertSelectorTextContains('.cert-action', 'Гледа през прозореца една минута.');
        self::assertSame(['Свали PDF', 'Свали картинка'], $crawler->filter('.cert-actions a')->each(static fn (Crawler $a) => $a->text()));
        self::assertSelectorNotExists('.cert-objections');
        self::assertSelectorTextNotContains('main', 'buro@zanimalnik.com');
        self::assertSame('noindex', $crawler->filter('meta[name="robots"]')->attr('content'));
        self::assertCount(0, $crawler->filter('link[rel="canonical"]'));
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        // public at once, with no check in between: its own page and the register
        $this->client->request('GET', '/u/'.$certificate->getId());
        self::assertSelectorTextContains('.cert-name', 'Пазителя на третия етаж');
        $this->client->request('GET', '/udostoverenia/registar');
        self::assertSelectorTextContains('.cert-entry-name', 'Пазителя на третия етаж');
    }

    public function testTheFieldsWithALimitCountTheCharactersLeft(): void
    {
        $crawler = $this->client->request('GET', self::FORM);

        foreach (['name' => '40', 'action' => '200'] as $field => $max) {
            $input = $crawler->filter('#certificate_'.$field);
            self::assertSame($max, $input->attr('maxlength'));
            self::assertSame('counter', $input->closest('.field')->attr('data-controller'));
            self::assertStringEndsWith('certificate_'.$field.'_counter', (string) $input->attr('aria-describedby'));
            self::assertSelectorTextSame('#certificate_'.$field.'_counter[data-counter-target="output"]', 'До '.$max.' знака.');
            self::assertCount(1, $input->closest('.field')->filter('progress[data-counter-target="progress"][hidden]'));
        }
    }

    public function testALoggedInOwnerFindsTheCertificatesAmongThePersonalPages(): void
    {
        $this->client->request('GET', '/dnevnik/udostoverenia');
        self::assertResponseRedirects('/vhod');

        $user = $this->createUser('mila@example.com', ['ROLE_USER']);
        $this->client->loginUser($user);

        // one filter across the four histories and the timeline; "Дневник" stays lit in the main menu
        $sections = [
            '/dnevnik' => 'Всички записи',
            '/dnevnik/kuesti' => 'Куестове',
            '/dnevnik/vaprosi' => 'Таро въпроси',
            '/zaraka/belezhki' => 'Заръки',
            '/dnevnik/udostoverenia' => 'Удостоверения',
        ];
        foreach ($sections as $url => $section) {
            $crawler = $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
            self::assertSame(array_values($sections), $crawler->filter('.journal-filter a')->each(static fn ($a) => $a->text()), $url);
            self::assertSame(array_keys($sections), $crawler->filter('.journal-filter a')->each(static fn ($a) => $a->attr('href')), $url);
            self::assertSame($section, $crawler->filter('.journal-filter a[aria-current="page"]')->text(), $url);
            self::assertSame('Дневник', $crawler->filter('#site-nav a[aria-current="page"]')->text(), $url);
            self::assertSelectorTextNotContains('.account-head', 'mila@example.com', $url);
            self::assertSelectorExists('.site-account[href="/profil"]');
        }
        $this->client->request('GET', '/dnevnik/udostoverenia');
        self::assertSelectorTextContains('.empty-note', 'Още нямаш удостоверения.');

        // issued while logged in: kept with the account
        $this->submit(['certificate[name]' => 'Мила', 'certificate[action]' => 'Гледа през прозореца една минута.']);
        self::assertResponseStatusCodeSame(303);
        $public = $this->client->followRedirect()->filter('.cert-note a')->attr('href');
        $crawler = $this->client->request('GET', '/dnevnik/udostoverenia');
        self::assertSelectorTextSame('h1', 'Моите удостоверения');
        self::assertSelectorTextContains('.page-lead', '1 удостоверение');
        self::assertCount(1, $crawler->filter('.cert-register .cert-entry'));
        self::assertSame($public, $crawler->filter('.cert-entry-number')->attr('href'));
        self::assertSelectorTextSame('.cert-entry-name', 'Мила');
        self::assertSelectorTextSame('.cert-entry-action', 'Гледа през прозореца една минута.');
        self::assertSelectorTextContains('.cert-entry-date', 'г. · в публичния регистър');

        $this->client->click($crawler->filter('.cert-entry-number')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.cert-name', 'Мила');
        self::assertSelectorNotExists('.flash, .cert-note, .cert-objections');

        // issued without an account: becomes theirs when they open the owner's page logged in, but nobody else's after that
        $loose = static::getContainer()->get(\App\Certificate\CertificateIssuer::class)->issue('Иво', 'Изпи чаша вода бавно.');
        self::assertNull($loose->getUser());
        $this->client->request('GET', '/udostoverenie/'.$loose->getId().'/'.$loose->getSecret());
        self::assertCount(2, $this->client->request('GET', '/dnevnik/udostoverenia')->filter('.cert-register .cert-entry'));
        $this->client->loginUser($this->createUser('other@example.com', ['ROLE_USER']));
        $this->client->request('GET', '/udostoverenie/'.$loose->getId().'/'.$loose->getSecret());
        self::assertResponseIsSuccessful();
        self::assertCount(0, $this->client->request('GET', '/dnevnik/udostoverenia')->filter('.cert-register .cert-entry'));

        // deleting the account leaves the certificates in the register, no longer anybody's
        $this->em->clear();
        $this->em->remove($this->em->getRepository(\App\Entity\User::class)->find($user->getId()));
        $this->em->flush();
        $this->em->clear();
        self::assertNull($this->em->getRepository(\App\Entity\Certificate::class)->find($loose->getId())->getUser());
    }

    public function testJournalUsesPrivateLinksOnlyForHiddenCertificates(): void
    {
        $owner = $this->createUser('cards@example.com', ['ROLE_USER']);
        $visible = $this->certificate();
        $hidden = $this->certificate('Иво', hidden: true);
        $visible->setUser($owner);
        $hidden->setUser($owner);
        $this->em->flush();
        $this->client->loginUser($owner);

        $journal = $this->client->request('GET', '/dnevnik/udostoverenia');
        self::assertSelectorCount(2, '.cert-register .cert-entry');
        self::assertSelectorTextSame('.cert-entry:first-child .cert-entry-date', '2 декември 2026 г. · свалено от публичния регистър');
        self::assertSame('/u/'.$visible->getId(), $journal->filter('.cert-entry-number')->last()->attr('href'));
        self::assertStringNotContainsString($visible->getSecret(), $journal->html());
        self::assertSame($this->privateUrl($hidden), $journal->filter('.cert-entry-number')->first()->attr('href'));
        $this->client->click($journal->filter('.cert-entry-number')->first()->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.cert-name', 'Иво');
        self::assertSelectorNotExists('.flash, .cert-note a, .cert-objections');
        self::assertSelectorCount(2, '.cert-actions a[download]');

        $register = $this->client->request('GET', '/udostoverenia/registar');
        self::assertSelectorCount(1, '.cert-register .cert-entry');
        self::assertSelectorTextSame('.cert-entry-date', '2 декември 2026 г.');
        self::assertSame('/u/'.$visible->getId(), $register->filter('.cert-entry-number')->attr('href'));
        self::assertStringNotContainsString($visible->getSecret(), $register->html());
        self::assertStringNotContainsString($hidden->getSecret(), $register->html());
    }

    public function testBureauContactOnIssueFormAndRegister(): void
    {
        foreach ([self::FORM, '/udostoverenia/registar'] as $url) {
            $this->client->request('GET', $url);
            self::assertSelectorCount(1, '.cert-objections');
            self::assertSelectorTextSame('.cert-objections a[href="mailto:buro@zanimalnik.com"]', 'buro@zanimalnik.com');
        }
    }

    public function testWrongTextsAreShownNextToTheirFields(): void
    {
        $crawler = $this->submit(['certificate[name]' => '   ', 'certificate[action]' => str_repeat('а', 201)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->certificateCount());
        $errors = $crawler->filter('.field.has-error')->each(static fn (Crawler $field) => $field->filter('ul')->text());
        self::assertSame(['Полето е задължително.', 'Най-много 200 знака.'], $errors);
        // what was typed is not lost
        self::assertSame(str_repeat('а', 201), $crawler->filter('textarea[name="certificate[action]"]')->text());
    }

    public function testMarkupIsShownAsText(): void
    {
        $this->submit(['certificate[name]' => '<b>Мила</b>', 'certificate[action]' => '<script>alert(1)</script> "кавички" & още']);
        self::assertResponseStatusCodeSame(303);
        $certificate = $this->em->getRepository(Certificate::class)->findOneBy([]);

        $this->client->followRedirect();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringContainsString('&lt;b&gt;Мила&lt;/b&gt;', $html);

        // ... on the public page with its sharing tags too
        $this->client->request('GET', '/u/'.$certificate->getId());
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('<script>alert', $html);
        self::assertStringNotContainsString('<b>Мила', $html);

        // ... and the PDF is still made
        $this->client->request('GET', '/u/'.$certificate->getId().'/udostoverenie.pdf');
        self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
    }

    public function testTheHiddenFieldTheTimeOfLoadingAndForeignSites(): void
    {
        // the trap: the answer looks like a success, nothing is saved
        $this->submit(['certificate[website]' => 'spam']);
        self::assertResponseRedirects(self::FORM, 303);
        self::assertSame(0, $this->certificateCount());

        // sent back sooner than a person could
        $this->submit(openFor: 1);
        self::assertResponseStatusCodeSame(429);
        self::assertTrue($this->client->getResponse()->headers->has('Retry-After'));
        self::assertSelectorTextContains('.form-card', 'Изчакай няколко секунди и опитай отново.');

        // a stamp that this site did not issue
        $this->submit(['certificate[ts]' => (time() - 100).'.abc']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-card', 'Формулярът е изтекъл.');

        // a request from another site
        $form = $this->client->request('GET', self::FORM)->filter('form[name="certificate"]')->form();
        $form->setValues(['certificate[name]' => 'Мила', 'certificate[action]' => 'Отвън.', 'certificate[ts]' => static::getContainer()->get(FormStamp::class)->create(time() - 10)]);
        $this->client->submit($form, [], ['HTTP_ORIGIN' => 'https://drug-sajt.test', 'HTTP_REFERER' => 'https://drug-sajt.test/forma']);
        self::assertResponseStatusCodeSame(422);

        self::assertSame(0, $this->certificateCount());
    }

    public function testTheOwnersPageOpensOnlyWithTheSecretKey(): void
    {
        $certificate = $this->certificate();

        foreach (['/udostoverenie/'.$certificate->getId().'/'.str_repeat('0', 40), '/udostoverenie/'.$certificate->getId().'/x', '/udostoverenie/999999/'.$certificate->getSecret()] as $url) {
            $crawler = $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(200, $url);
            self::assertSelectorTextContains('main', self::BUREAU_TEXT, $url);
            self::assertStringNotContainsString('Полива фикуса.', $crawler->filter('body')->text(), $url);
            self::assertSame('noindex', $crawler->filter('meta[name="robots"]')->attr('content'));
        }

        foreach (['/udostoverenie.pdf', '/kartinka.png'] as $file) {
            $this->client->request('GET', '/udostoverenie/'.$certificate->getId().'/'.str_repeat('0', 40).$file);
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testTheOwnerKeepsPdfAndPictureEvenWhenTheCertificateIsHidden(): void
    {
        foreach ([false, true] as $hidden) {
            $certificate = $this->certificate('Пазителя на третия етаж', str_repeat('Щедро полива фикуса. ', 9), $hidden);

            $crawler = $this->client->request('GET', $this->privateUrl($certificate));
            self::assertSelectorTextContains('.cert-name', 'Пазителя на третия етаж');
            // a hidden certificate has no public address to point to
            self::assertCount($hidden ? 0 : 1, $crawler->filter('.cert-note a'));

            $this->client->request('GET', $this->privateUrl($certificate, '/udostoverenie.pdf'));
            self::assertResponseIsSuccessful();
            self::assertResponseHeaderSame('Content-Type', 'application/pdf');
            self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
            self::assertStringContainsString('udostoverenie-'.$certificate->getNumber().'.pdf', (string) $this->client->getResponse()->headers->get('Content-Disposition'));

            $this->client->request('GET', $this->privateUrl($certificate, '/kartinka.png'));
            self::assertResponseIsSuccessful();
            self::assertResponseHeaderSame('Content-Type', 'image/png');
            // a whole A4 sheet, lying, at 150 dots per inch
            self::assertSame([CertificateImage::LONG, CertificateImage::SHORT], $this->pictureSize());
            self::assertSame([1754, 1240], $this->pictureSize());
            self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        }
    }

    public function testTheQrCodeLeadsToThePublicPage(): void
    {
        $certificate = $this->certificate();

        // the picture as a whole is read the way a phone would read it
        $this->client->request('GET', $this->privateUrl($certificate, '/kartinka.png'));
        $result = (new QRCode())->readFromBlob((string) $this->client->getResponse()->getContent());

        self::assertSame('http://localhost/u/'.$certificate->getId(), (string) $result);
    }

    public function testCertificateTitlesForSearchAndSharing(): void
    {
        $certificate = $this->certificate('Мила', "Спаси\nпоследното парче торта.");
        $number = $certificate->getNumber();
        foreach ([
            self::FORM => 'Създай забавна грамота онлайн – безплатен PDF · Занималник',
            '/en/certificates' => 'Free funny certificate maker – printable PDF · Zanimalnik',
            '/udostoverenia/registar' => 'Забавни грамоти и удостоверения – публичен регистър · Занималник',
            '/en/certificates/register' => 'Funny award certificates – public register · Zanimalnik',
            '/u/'.$certificate->getId() => "Спаси последното парче торта – Удостоверение № $number · Занималник",
            '/en/u/'.$certificate->getId() => "Спаси последното парче торта – Certificate No. $number · Zanimalnik",
        ] as $url => $title) {
            $page = $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextSame('title', $title);
            self::assertSame($title, $page->filter('meta[property="og:title"]')->attr('content'));
            $graph = json_decode($page->filter('script[type="application/ld+json"]')->text(), true);
            self::assertSame($title, $graph['@graph'][0]['name']);
        }

        $long = $this->certificate('Иво', str_repeat('Полива фикуса ', 10).'всяка сутрин.');
        $this->client->request('GET', '/u/'.$long->getId());
        self::assertSelectorTextContains('title', 'фикуса… – Удостоверение № '.$long->getNumber());
        self::assertSelectorTextContains('.cert-action', 'всяка сутрин.');
    }

    public function testThePublicPageShowsEveryCertificateThatIsNotHidden(): void
    {
        // whatever the check advises, the certificate stays public: its answer hides nothing
        foreach ([null, CertificateStatus::Approved, CertificateStatus::Unsure, CertificateStatus::Rejected] as $advice) {
            $certificate = $this->certificate('Пазителя', 'Гледа през прозореца.', advice: $advice);
            $crawler = $this->client->request('GET', '/u/'.$certificate->getId());

            self::assertResponseIsSuccessful();
            self::assertCount(1, $crawler->filter('h1'));
            self::assertSelectorTextContains('.cert-number', '№ '.$certificate->getNumber());
            self::assertSelectorTextContains('.cert-name', 'Пазителя');
            self::assertSelectorTextContains('.cert-action', 'Гледа през прозореца.');
            self::assertSelectorTextContains('.cert-legal', self::LEGAL);
            self::assertSelectorTextContains('.cert-actions', 'Издай си и ти');
            self::assertSelectorNotExists('.cert-objections');
            self::assertSelectorTextNotContains('main', 'buro@zanimalnik.com');
            self::assertCount(0, $crawler->filter('meta[name="robots"]'));
            self::assertSame('http://localhost/u/'.$certificate->getId(), $crawler->filter('link[rel="canonical"]')->attr('href'));
            // shared links show the wide card, not the A4 sheet
            self::assertSame('http://localhost/u/'.$certificate->getId().'/spodelyane.png', $crawler->filter('meta[property="og:image"]')->attr('content'));
            self::assertSame('1200', $crawler->filter('meta[property="og:image:width"]')->attr('content'));
            // the secret key and the advice of the check are never part of a public page
            self::assertStringNotContainsString($certificate->getSecret(), (string) $this->client->getResponse()->getContent());
            self::assertStringNotContainsString('причина', (string) $this->client->getResponse()->getContent());

            foreach (['/udostoverenie.pdf' => 'application/pdf', '/kartinka.png' => 'image/png', '/spodelyane.png' => 'image/png'] as $file => $type) {
                $this->client->request('GET', '/u/'.$certificate->getId().$file);
                self::assertResponseIsSuccessful();
                self::assertResponseHeaderSame('Content-Type', $type);
            }
            self::assertSame([1200, 630], $this->pictureSize());
        }
    }

    public function testTheFormOffersEverySolemnTextAndEveryDesign(): void
    {
        $crawler = $this->client->request('GET', self::FORM);

        $values = static fn (string $field) => $crawler->filter('input[name="certificate['.$field.']"]')->each(static fn (Crawler $input) => $input->attr('value'));
        self::assertSame(['vyara', 'dumi', 'fakt', 'vechnost', 'bez'], $values('legal'));
        self::assertSame(['pergament', 'kantselaria', 'gramota'], $values('design'));
        self::assertSame(['horizontalno', 'vertikalno'], $values('orientation'));
        self::assertSame('horizontalno', $crawler->filter('input[name="certificate[orientation]"][checked]')->attr('value'));
        self::assertSame('vyara', $crawler->filter('input[name="certificate[legal]"][checked]')->attr('value'));
        self::assertSame('pergament', $crawler->filter('input[name="certificate[design]"][checked]')->attr('value'));
        // every text is there to be read before it is chosen
        self::assertCount(4, $crawler->filter('.cert-option-text'));
        self::assertSelectorTextContains('.cert-choice', 'Без тържествен текст');
    }

    public function testTheFormCarriesAPreviewForTheScriptToFillIn(): void
    {
        $crawler = $this->client->request('GET', self::FORM);

        // next to the form, and hidden until the script shows it: without scripts it could not follow the fields
        $desk = $crawler->filter('.cert-desk[data-controller="certificate-preview"]');
        self::assertCount(1, $desk->filter('form[name="certificate"]'));
        $preview = $desk->filter('.cert-preview[hidden]');
        self::assertCount(1, $preview);
        // every solemn text is there to be switched to; the ornaments are a picture the script changes
        self::assertSame(
            ['vyara', 'dumi', 'fakt', 'vechnost'],
            $preview->filter('.cert-legal[hidden]')->each(static fn (Crawler $text) => $text->attr('data-value')),
        );
        self::assertSame('/udostoverenia/ramka/pergament/horizontalno.svg', $preview->filter('img.cert-ornament')->attr('src'));
        self::assertSame('/udostoverenia/ramka/-design-/-orientation-.svg', $preview->filter('img.cert-ornament')->attr('data-url'));
        self::assertCount(1, $preview->filter('.cert-sheet.cert-sheet-horizontalno'));
        self::assertCount(1, $preview->filter('.cert-sheet.cert-design-pergament'));
        self::assertCount(1, $preview->filter('svg.cert-seal-om'));
        // a number is given only when the certificate is issued
        self::assertStringNotContainsString('000', $preview->filter('.cert-number')->text());
        // the places and the boxes the script fits the texts into are those of the PDF and the picture, for both ways to turn the sheet
        $rules = json_decode((string) $desk->attr('data-certificate-preview-rules-value'), true);
        self::assertSame(CertificateLayout::rules(), $rules);
        self::assertSame(['horizontalno', 'vertikalno'], array_keys($rules['sheets']));
    }

    public function testThePageShowsTheSheetOfThePdf(): void
    {
        $certificate = $this->certificate('Пазителя на третия етаж', str_repeat('Щедро полива фикуса. ', 9), design: CertificateDesign::Office);
        $sheet = $this->client->request('GET', '/u/'.$certificate->getId())->filter('.cert-sheet');

        // the frame and the ornaments of its own design, the QR code and the address of the site
        self::assertSame('/udostoverenia/ramka/kantselaria/horizontalno.svg', $sheet->filter('img.cert-ornament')->attr('src'));
        self::assertStringContainsString('--sheet-w: 297; --sheet-h: 210;', (string) $sheet->attr('style'));
        self::assertStringStartsWith('data:image/png;base64,', (string) $sheet->filter('.cert-qr img')->attr('src'));
        self::assertSelectorTextContains('.cert-site', 'zanimalnik.com');
        // a long text arrives broken into lines that fit, with whole words on each
        self::assertGreaterThan(1, $sheet->filter('.cert-action div')->count());
        self::assertSame(trim(str_repeat('Щедро полива фикуса. ', 9)), $sheet->filter('.cert-action')->text());
    }

    public function testTheLinesOfTheActionAreKept(): void
    {
        $certificate = $this->certificate('Мила', "Полива фикуса.\nБрои листата му.\nМълчи.");

        $sheet = $this->client->request('GET', '/u/'.$certificate->getId())->filter('.cert-sheet');
        self::assertSame(['Полива фикуса.', 'Брои листата му.', 'Мълчи.'], $sheet->filter('.cert-action div')->each(static fn (Crawler $line) => $line->text()));

        $layout = static::getContainer()->get(CertificateLayout::class)->of($certificate);
        self::assertSame(['Полива фикуса.', 'Брои листата му.', 'Мълчи.'], $layout['action_lines']['lines']);
    }

    public function testTheSolemnTextStandsAtTheBottomOfTheSheet(): void
    {
        $certificate = $this->certificate('Пазителя', 'Гледа през прозореца.', legal: CertificateLegal::Word);
        $sheet = $this->client->request('GET', '/u/'.$certificate->getId())->filter('.cert-sheet');

        // not among the fields, but after them, and placed from the bottom of the sheet
        self::assertCount(0, $sheet->filter('.cert-fields .cert-legal'));
        self::assertCount(1, $sheet->filter('.cert-fields ~ .cert-legal'));
        self::assertStringContainsString('Свидетели не са разпитвани', $sheet->filter('.cert-legal')->text());
        self::assertStringContainsString('--sheet-legal: 160;', (string) $sheet->attr('style'));

        foreach (CertificateOrientation::cases() as $orientation) {
            $places = CertificateLayout::geometry($orientation);
            // right above the bottom row with the date, the seal and the QR code
            self::assertLessThanOrEqual($places['date'], $places['legal']['bottom'], $orientation->value);
            self::assertGreaterThanOrEqual($places['date'] - 30, $places['legal']['bottom'], $orientation->value);
        }
    }

    public function testASheetCanBeTurnedUpright(): void
    {
        $this->submit(['certificate[orientation]' => 'vertikalno']);
        $certificate = $this->em->getRepository(Certificate::class)->findOneBy([]);
        self::assertSame(CertificateOrientation::Vertical, $certificate->getOrientation());

        $sheet = $this->client->followRedirect()->filter('.cert-sheet');
        self::assertCount(1, $sheet->filter('.cert-sheet-vertikalno'));
        self::assertStringContainsString('--sheet-w: 210; --sheet-h: 297;', (string) $sheet->attr('style'));
        self::assertSame('/udostoverenia/ramka/pergament/vertikalno.svg', $sheet->filter('img.cert-ornament')->attr('src'));

        $this->client->request('GET', $this->privateUrl($certificate, '/kartinka.png'));
        self::assertSame([1240, 1754], $this->pictureSize());
        $this->client->request('GET', '/u/'.$certificate->getId().'/spodelyane.png');
        self::assertSame([1200, 630], $this->pictureSize());
        // an upright page: twice as far down as across, in points
        $this->client->request('GET', $this->privateUrl($certificate, '/udostoverenie.pdf'));
        self::assertMatchesRegularExpression('~/MediaBox\s*\[0(\.0+)? 0(\.0+)? 595\.\d+ 841\.\d+\]~', (string) $this->client->getResponse()->getContent());
    }

    public function testTheQrCodeIsSmallAndClearOfTheTexts(): void
    {
        foreach (CertificateOrientation::cases() as $orientation) {
            $sheet = CertificateLayout::geometry($orientation);
            self::assertSame(36, $sheet['qr']['size']);
            // in the bottom row, inside the margins, with room for the address of the site under it
            self::assertSame($sheet['width'] - CertificateLayout::MARGIN, $sheet['qr']['x'] + $sheet['qr']['size']);
            self::assertLessThanOrEqual($sheet['height'] - CertificateLayout::MARGIN, $sheet['qr']['y'] + $sheet['qr']['size'] + 7);

            // the tallest the fields can be, with the solemn text and without it
            $labels = 2 * CertificateLayout::LABEL + CertificateLayout::FIELD_GAP;
            $with = $sheet['fields'] + $labels + $sheet['with']['name'] + $sheet['with']['action'];
            $without = $sheet['fields'] + $labels + $sheet['without']['name'] + $sheet['without']['action'];
            // with the solemn text, they end above its box
            self::assertLessThanOrEqual($sheet['legal']['bottom'] - $sheet['legal']['height'], $with, $orientation->value);
            // they end above the date, and either above the code or to the left of it
            self::assertLessThanOrEqual($sheet['date'], max($with, $without), $orientation->value);
            self::assertTrue(
                max($with, $without) <= $sheet['qr']['y'] || CertificateLayout::MARGIN + $sheet['text'] < $sheet['qr']['x'],
                $orientation->value,
            );
        }
    }

    public function testEveryDesignHasItsOwnOrnamentsForBothWaysToTurnTheSheet(): void
    {
        $drawn = [];
        foreach (CertificateDesign::cases() as $design) {
            foreach (CertificateOrientation::cases() as $orientation) {
                $case = $design->value.'/'.$orientation->value;
                [$width, $height] = $orientation->page();

                $this->client->request('GET', '/udostoverenia/ramka/'.$case.'.svg');
                self::assertResponseIsSuccessful();
                self::assertResponseHeaderSame('Content-Type', 'image/svg+xml');
                self::assertStringContainsString('public', (string) $this->client->getResponse()->headers->get('Cache-Control'));
                $svg = (string) $this->client->getResponse()->getContent();
                self::assertSame(CertificateOrnament::svg($design, $orientation), $svg);
                self::assertNotFalse(simplexml_load_string($svg), $case);
                self::assertStringContainsString('viewBox="0 0 '.$width.' '.$height.'"', $svg);
                $drawn[] = $svg;

                // everything stays near the edges of the sheet, clear of the texts
                foreach (CertificateOrnament::shapes($design, $orientation) as $shape) {
                    foreach ('dot' === $shape[0] ? [[$shape[1], $shape[2]]] : $shape[1] as [$x, $y]) {
                        $fromEdge = min($x, $width - $x, $y, $height - $y);
                        self::assertGreaterThan(0, $fromEdge, $case);
                        self::assertLessThanOrEqual(CertificateOrnament::BAND, $fromEdge, $case);
                    }
                }
            }
        }
        self::assertCount(6, array_unique($drawn));

        foreach (['nonsense/horizontalno', 'gramota/nonsense'] as $made) {
            $this->client->request('GET', '/udostoverenia/ramka/'.$made.'.svg');
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testTheChosenTextAndDesignAreOnTheCertificate(): void
    {
        $crawler = $this->submit(['certificate[legal]' => 'fakt', 'certificate[design]' => 'gramota']);
        $certificate = $this->em->getRepository(Certificate::class)->findOneBy([]);
        self::assertSame(CertificateLegal::Fact, $certificate->getLegal());
        self::assertSame(CertificateDesign::Diploma, $certificate->getDesign());

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.cert-legal', 'го обявява за свършен факт');
        self::assertCount(1, $crawler->filter('.cert-sheet.cert-design-gramota'));
        // the mark of the Bureau: the Om sign inside the seal
        self::assertCount(1, $crawler->filter('.cert-seal svg.cert-seal-om'));
    }

    public function testACertificateCanBeWithoutTheSolemnText(): void
    {
        $this->submit(['certificate[legal]' => 'bez', 'certificate[design]' => 'kantselaria']);
        $certificate = $this->em->getRepository(Certificate::class)->findOneBy([]);
        self::assertNull($certificate->getLegal());
        self::assertSame(CertificateDesign::Office, $certificate->getDesign());

        foreach ([$this->privateUrl($certificate), '/u/'.$certificate->getId()] as $url) {
            $crawler = $this->client->request('GET', $url);
            self::assertSelectorTextContains('.cert-name', 'Пазителя на третия етаж');
            self::assertCount(0, $crawler->filter('.cert-legal'));
        }
    }

    public function testEveryDesignAndEveryTextMakeAPdfAndAPictureBothWays(): void
    {
        $longest = [str_repeat('Щ', Certificate::NAME_MAX), str_repeat('Ж', Certificate::ACTION_MAX)];

        foreach (CertificateOrientation::cases() as $orientation) {
            $size = CertificateOrientation::Horizontal === $orientation ? [1754, 1240] : [1240, 1754];
            foreach (CertificateDesign::cases() as $design) {
                foreach ([...CertificateLegal::cases(), null] as $legal) {
                    $certificate = $this->certificate(...$longest, design: $design, legal: $legal, orientation: $orientation);
                    $case = $orientation->value.' / '.$design->value.' / '.($legal->value ?? 'bez');

                    $this->client->request('GET', '/u/'.$certificate->getId().'/udostoverenie.pdf');
                    self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent(), $case);
                    // however long the texts are, the certificate stays one sheet
                    self::assertSame(1, preg_match_all('~/Type\s*/Page\b~', (string) $this->client->getResponse()->getContent()), $case);

                    $this->client->request('GET', '/u/'.$certificate->getId().'/kartinka.png');
                    self::assertSame($size, $this->pictureSize(), $case);
                    self::assertSame('http://localhost/u/'.$certificate->getId(), (string) (new QRCode())->readFromBlob((string) $this->client->getResponse()->getContent()), $case);
                }
            }
        }
    }

    public function testAHiddenCertificateLooksLikeANumberThatDoesNotExist(): void
    {
        $hidden = $this->certificate('Скрит', 'Тайно действие.', hidden: true);
        foreach (['/udostoverenie.pdf', '/kartinka.png', '/spodelyane.png'] as $file) {
            $this->client->request('GET', '/u/'.$hidden->getId().$file);
            self::assertResponseStatusCodeSame(404);
        }

        $shown = [
            $this->bureauPage('/u/'.$hidden->getId()),
            $this->bureauPage('/u/999999'),
            // a number no table could hold
            $this->bureauPage('/u/99999999999999999999'),
        ];

        // nothing tells the cases apart
        self::assertCount(1, array_unique($shown));
    }

    /** @return string what the visitor sees */
    private function bureauPage(string $url): string
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(200, $url);
        self::assertSelectorTextContains('main', self::BUREAU_TEXT, $url);
        self::assertSelectorTextContains('main', 'Издай си и ти', $url);
        self::assertSame('noindex', $crawler->filter('meta[name="robots"]')->attr('content'), $url);
        self::assertStringNotContainsString('Скрит', $crawler->filter('html')->html(), $url);
        self::assertStringNotContainsString('Тайно действие', $crawler->filter('html')->html(), $url);

        return $crawler->filter('html')->html();
    }

    public function testTheRegisterListsEverythingThatIsNotHiddenNewestFirst(): void
    {
        $this->client->request('GET', '/udostoverenia/registar');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.empty-note', 'В регистъра още няма вписани удостоверения.');

        $this->certificate('Първи', 'Действие едно.');
        $this->certificate('Скрит', 'Скрито действие.', hidden: true);
        $this->certificate('Втори', 'Действие две.', advice: CertificateStatus::Rejected);
        $last = $this->certificate('Трети', 'Действие три.', advice: CertificateStatus::Unsure);

        $crawler = $this->client->request('GET', '/udostoverenia/registar');
        self::assertSame(['Трети', 'Втори', 'Първи'], $crawler->filter('.cert-entry-name')->each(static fn (Crawler $name) => $name->text()));
        self::assertSame('/u/'.$last->getId(), $crawler->filter('.cert-entry-number')->first()->attr('href'));
        self::assertStringNotContainsString('Скрит', $crawler->filter('body')->text());
        self::assertCount(0, $crawler->filter('.journal-pages'));
    }

    public function testTheRegisterHasPages(): void
    {
        for ($i = 1; $i <= 21; ++$i) {
            $this->em->persist(new Certificate('Име '.$i, 'Действие.', new \DateTimeImmutable()));
        }
        $this->em->flush();

        $crawler = $this->client->request('GET', '/udostoverenia/registar');
        self::assertCount(20, $crawler->filter('.cert-entry'));
        self::assertSelectorTextContains('.journal-pages', 'Страница 1 от 2');

        $crawler = $this->client->request('GET', '/udostoverenia/registar?stranitsa=2');
        self::assertSelectorTextContains('title', 'Страница 2 от 2');
        self::assertSelectorExists('link[hreflang="en"][href="http://localhost/en/certificates/register?stranitsa=2"]');
        self::assertSame(['Име 1'], $crawler->filter('.cert-entry-name')->each(static fn (Crawler $name) => $name->text()));

        // a page that does not exist is the last one
        $crawler = $this->client->request('GET', '/udostoverenia/registar?stranitsa=99');
        self::assertSelectorTextContains('.journal-pages', 'Страница 2 от 2');
    }

    public function testSitemapRobotsAndTheMenu(): void
    {
        $public = $this->certificate('Пазителя', 'Гледа.');
        $hidden = $this->certificate(hidden: true);

        $this->client->request('GET', '/sitemap.xml');
        $sitemap = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('<loc>http://localhost/udostoverenia</loc>', $sitemap);
        self::assertStringContainsString('<loc>http://localhost/udostoverenia/registar</loc>', $sitemap);
        self::assertStringContainsString('<loc>http://localhost/u/'.$public->getId().'</loc>', $sitemap);
        self::assertStringNotContainsString('/u/'.$hidden->getId().'<', $sitemap);
        self::assertStringNotContainsString('/udostoverenie/', $sitemap);

        $this->client->request('GET', '/robots.txt');
        $robots = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Disallow: /udostoverenie/', $robots);
        self::assertStringContainsString('Disallow: /api/moderation', $robots);

        $this->client->request('GET', '/llms.txt');
        self::assertStringContainsString('[Бюро за удостоверения](http://localhost/udostoverenia)', (string) $this->client->getResponse()->getContent());

        $crawler = $this->client->request('GET', self::FORM);
        self::assertSame('page', $crawler->filter('#site-nav a[href="/udostoverenia"]')->attr('aria-current'));
        self::assertSame('Бюро за удостоверения', $crawler->filter('#site-nav a[href="/udostoverenia"]')->attr('aria-label'));
        // it is in the menu, so the footer does not repeat it
        self::assertCount(0, $crawler->filter('.site-footer a[href="/udostoverenia"]'));
    }
}

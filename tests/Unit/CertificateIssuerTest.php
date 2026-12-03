<?php

namespace App\Tests\Unit;

use App\Certificate\CertificateDesign;
use App\Certificate\CertificateIssuer;
use App\Certificate\CertificateLegal;
use App\Certificate\CertificateOrientation;
use App\Certificate\InvalidCertificate;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** The rules for the two texts of a certificate. */
final class CertificateIssuerTest extends TestCase
{
    private function issuer(): CertificateIssuer
    {
        return new CertificateIssuer($this->createStub(EntityManagerInterface::class), new MockClock());
    }

    public function testTextsAreTrimmedAndTheActionKeepsItsLines(): void
    {
        $texts = $this->issuer()->clean(['name' => "  Пазителя \t на\nтретия   етаж ", 'action' => "\n Гледа  през\tпрозореца. \r\n\r\n \rЕдна минута.\n"]);

        self::assertSame(['name' => 'Пазителя на третия етаж', 'action' => "Гледа през прозореца.\nЕдна минута."], $texts);
    }

    public function testLineBreaksCountTowardsTheLength(): void
    {
        self::assertSame(200, mb_strlen($this->issuer()->clean(['name' => 'Мила', 'action' => str_repeat('ж', 100)."\r\n".str_repeat('ж', 99)])['action']));

        $this->expectException(InvalidCertificate::class);
        $this->issuer()->clean(['name' => 'Мила', 'action' => str_repeat('ж', 100)."\n".str_repeat('ж', 100)]);
    }

    public function testTheLongestAllowedTextsAreAccepted(): void
    {
        $texts = $this->issuer()->clean(['name' => str_repeat('Щ', 40), 'action' => str_repeat('ж', 200)]);

        self::assertSame(40, mb_strlen($texts['name']));
        self::assertSame(200, mb_strlen($texts['action']));
    }

    public function testTheDesignTheSolemnTextAndTheOrientationAreChosenFromFixedLists(): void
    {
        $issue = fn (mixed $design, mixed $legal, mixed $orientation = null) => $this->issuer()->issue('Мила', 'Полива фикуса.', $design, $legal, $orientation);

        self::assertSame(CertificateOrientation::Vertical, $issue('gramota', 'fakt', 'vertikalno')->getOrientation());

        $chosen = $issue('gramota', 'vechnost');
        self::assertSame(CertificateDesign::Diploma, $chosen->getDesign());
        self::assertSame(CertificateLegal::Eternity, $chosen->getLegal());

        // "bez" is the visitor's choice to have no solemn text
        self::assertNull($issue('pergament', CertificateLegal::NONE)->getLegal());

        // anything that is not on the lists: the default look, and no text put in the visitor's mouth
        foreach ([null, '', 'nonsense', ['gramota'], 7] as $made) {
            $certificate = $issue($made, $made, $made);
            self::assertSame(CertificateOrientation::DEFAULT, $certificate->getOrientation());
            self::assertSame(CertificateDesign::DEFAULT, $certificate->getDesign());
            self::assertNull($certificate->getLegal());
        }
    }

    public function testLinksAndMarkupAreNotRefused(): void
    {
        // decided with the owner: the check reads the texts, the form does not judge them
        $texts = $this->issuer()->clean(['name' => '<b>Мила</b>', 'action' => 'Посети https://example.com & се върна.']);

        self::assertSame('<b>Мила</b>', $texts['name']);
        self::assertSame('Посети https://example.com & се върна.', $texts['action']);
    }

    public static function wrongTexts(): iterable
    {
        yield 'empty name' => ['', 'Действие.', ['name' => 'error.required']];
        yield 'only spaces' => [" \n\t ", 'Действие.', ['name' => 'error.required']];
        yield 'only empty lines' => ['Мила', " \r\n\n ", ['action' => 'error.required']];
        yield 'both empty' => ['', '', ['name' => 'error.required', 'action' => 'error.required']];
        yield 'not a string' => [['Мила'], 'Действие.', ['name' => 'error.required']];
        yield 'missing' => [null, null, ['name' => 'error.required', 'action' => 'error.required']];
        yield 'name too long' => [str_repeat('а', 41), 'Действие.', ['name' => 'error.too_long']];
        yield 'action too long' => ['Мила', str_repeat('а', 201), ['action' => 'error.too_long']];
        yield 'control character' => ["Ми\x00ла", 'Действие.', ['name' => 'error.characters']];
        yield 'escape character' => ['Мила', "Действие\x1B[31m.", ['action' => 'error.characters']];
        yield 'text direction mark' => ["Мила\u{202E}", 'Действие.', ['name' => 'error.characters']];
        yield 'broken encoding' => ["Мил\xD0", 'Действие.', ['name' => 'error.characters']];
    }

    /** @param array<string, string> $expected field => message key */
    #[DataProvider('wrongTexts')]
    public function testWrongTextsAreRefused(mixed $name, mixed $action, array $expected): void
    {
        try {
            $this->issuer()->clean(['name' => $name, 'action' => $action]);
            self::fail('The texts were accepted.');
        } catch (InvalidCertificate $e) {
            self::assertSame($expected, array_map(static fn (array $error) => $error[0], $e->fields));
        }
    }

    public function testTheLimitIsPartOfTheMessage(): void
    {
        try {
            $this->issuer()->clean(['name' => str_repeat('а', 41), 'action' => str_repeat('а', 201)]);
            self::fail('The texts were accepted.');
        } catch (InvalidCertificate $e) {
            self::assertSame(['%limit%' => 40], $e->fields['name'][1]);
            self::assertSame(['%limit%' => 200], $e->fields['action'][1]);
        }
    }
}

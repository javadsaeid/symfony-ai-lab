<?php

namespace App\Tests\Ai;

use App\Ai\DealDraft;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Validator\Validation;

final class DealDraftTest extends TestCase
{
    private function validator(): ValidatorInterface
    {
        // Standalone (no kernel): attribute constraints must be opted into.
        return Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }
    private function validDraft(): DealDraft
    {
        $draft = new DealDraft();
        $draft->title = 'Warehouse Automation';
        $draft->company = 'Acme Manufacturing';
        $draft->value = 50000.0;
        $draft->stage = 'lead';
        $draft->closeDate = '2027-03-31';

        return $draft;
    }

    public function testValidDraftHasNoViolations(): void
    {
        $violations = $this->validator()->validate($this->validDraft());

        self::assertCount(0, $violations);
    }

    public function testEmptyCloseDateIsValid(): void
    {
        $draft = $this->validDraft();
        $draft->closeDate = '';

        self::assertCount(0, $this->validator()->validate($draft));
        self::assertNull($draft->toArray()['closeDate']);
    }

    /** @return iterable<string, array{0: callable(DealDraft): void, 1: string}> */
    public static function invalidDrafts(): iterable
    {
        yield 'blank title' => [static function (DealDraft $d): void { $d->title = ''; }, 'title'];
        yield 'negative value' => [static function (DealDraft $d): void { $d->value = -5.0; }, 'value'];
        yield 'unknown stage' => [static function (DealDraft $d): void { $d->stage = 'thinking'; }, 'stage'];
        yield 'non-ISO closeDate' => [static function (DealDraft $d): void { $d->closeDate = 'next tuesday'; }, 'closeDate'];
    }

    #[DataProvider('invalidDrafts')]
    public function testInvalidDraftReportsField(callable $mutate, string $field): void
    {
        $draft = $this->validDraft();
        $mutate($draft);

        $violations = $this->validator()->validate($draft);
        $fields = array_map(static fn ($v): string => (string) $v->getPropertyPath(), iterator_to_array($violations));

        self::assertContains($field, $fields);
    }

    public function testToArrayFormatsMoneyAndDateForDoctrine(): void
    {
        $data = $this->validDraft()->toArray();

        self::assertSame('50000.00', $data['value']);
        self::assertInstanceOf(\DateTimeImmutable::class, $data['closeDate']);
        self::assertSame('2027-03-31', $data['closeDate']->format('Y-m-d'));
    }
}

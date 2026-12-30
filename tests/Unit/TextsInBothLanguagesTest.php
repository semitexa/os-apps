<?php

declare(strict_types=1);

namespace Semitexa\OsApps\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TextsInBothLanguagesTest extends TestCase
{
    /** Keys put together from a prefix and a value: every value has to have its text. */
    private const array MADE_OF_A_VALUE = [
        'states' => ['default', 'on', 'restricted', 'off'],
        'choose' => ['default', 'on', 'restricted', 'off'],
        'audience' => ['staff', 'members'],
        'unmanaged' => ['not-allowed', 'operator', 'essential'],
        'because' => ['default', 'on', 'off', 'admin', 'granted', 'group', 'not-granted', 'staff-only', 'not-for-role', 'not-of-site', 'no-sign-in'],
        'said' => ['staff-only', 'not-for-role'],
        'did' => ['state', 'grant', 'revoke', 'forget', 'group-create', 'group-rename', 'member-add', 'member-remove'],
    ];

    #[Test]
    public function both_packs_say_the_same_things_with_the_same_blanks(): void
    {
        [$en, $uk] = [self::pack('en'), self::pack('uk')];

        self::assertSame(array_keys($en), array_keys($uk));
        self::assertSame(array_map(self::blanks(...), $en), array_map(self::blanks(...), $uk));
        foreach ([...array_values($en), ...array_values($uk)] as $i => $text) {
            self::assertNotSame('', trim($text), 'nothing is said by ' . array_keys($en)[$i % count($en)]);
        }
        foreach ($uk as $key => $text) {
            self::assertDoesNotMatchRegularExpression('/[ыэёъ]/iu', $text, $key);
        }
    }

    #[Test]
    public function every_text_the_package_asks_for_is_there_and_every_one_there_is_asked_for(): void
    {
        $asked = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src', \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof \SplFileInfo && in_array($file->getExtension(), ['php', 'twig'], true)) {
                $source = file_get_contents($file->getPathname());
                self::assertIsString($source, $file->getPathname());
                preg_match_all("/'os-apps\.([a-z][a-z.-]*[a-z])'|\bwords\.([a-z]+)\b|\bwords\['([a-z.-]+)'\]/", $source, $found);
                $asked = [...$asked, ...array_filter([...$found[1], ...$found[2], ...$found[3]])];
            }
        }
        foreach (self::MADE_OF_A_VALUE as $prefix => $values) {
            foreach ($values as $value) {
                $asked[] = $prefix . '.' . $value;
            }
        }
        // The names of the forms are written the same way.
        $forms = ['state', 'grant-person', 'grant-group', 'take-back', 'group-create', 'group-rename', 'member-add', 'member-remove'];
        $there = array_keys(self::pack('en'));

        self::assertSame([], array_values(array_diff($asked, $there, $forms)), 'asked for and written nowhere');
        self::assertSame([], array_values(array_diff($there, $asked)), 'written and never asked for');
    }

    /** @return array<string, string> */
    private static function pack(string $language): array
    {
        $pack = json_decode((string) file_get_contents(dirname(__DIR__, 2) . "/src/Application/View/locales/{$language}.json"), true, 4, JSON_THROW_ON_ERROR);
        self::assertIsArray($pack);
        self::assertContainsOnly('string', $pack);
        ksort($pack);

        /** @var array<string, string> $pack */
        return $pack;
    }

    /** @return list<string> */
    private static function blanks(string $text): array
    {
        preg_match_all('/{{(\w+)}}/', $text, $found);
        $blanks = array_values(array_unique($found[1]));
        sort($blanks);

        return $blanks;
    }
}

<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Tests\Identity;

/*
 * Shared vectors of the arguments digest: contracts/vectors/identity-arguments-digest.json at the
 * repository root. Every SDK must reproduce each `vectors[].digest` and refuse each `rejected[].json`.
 * The package checkout on its own carries no contracts/ folder; the vector tests are skipped there.
 */

use Lunixi\Sdk\Exception\ConfigurationException;
use Lunixi\Sdk\Identity\ArgumentsDigest;
use PHPUnit\Framework\TestCase;

final class ArgumentsDigestTest extends TestCase
{
    private static function vectorFile(): string
    {
        return dirname(__DIR__, 3) . '/contracts/vectors/identity-arguments-digest.json';
    }

    /** Decoded with objects kept, so `{}` and `[]` stay apart. */
    private static function suite(): ?\stdClass
    {
        if (!is_file(self::vectorFile())) {
            return null;
        }
        $suite = json_decode((string) file_get_contents(self::vectorFile()));

        return $suite instanceof \stdClass ? $suite : null;
    }

    public function testEveryVectorMatchesAndEveryRejectedInputIsRefused(): void
    {
        $suite = self::suite();
        if ($suite === null) {
            $this->markTestSkipped('contracts/ is not in this checkout.');
        }
        $this->assertGreaterThanOrEqual(10, count($suite->vectors));
        $this->assertGreaterThanOrEqual(3, count($suite->rejected));
        foreach ($suite->vectors as $vector) {
            $this->assertSame($vector->canonical, ArgumentsDigest::canonicalJson($vector->value), $vector->name);
            $this->assertSame($vector->digest, ArgumentsDigest::of($vector->value), $vector->name);
        }
        foreach ($suite->rejected as $rejected) {
            try {
                ArgumentsDigest::of(json_decode($rejected->json));
                $this->fail($rejected->name . ' must be refused.');
            } catch (ConfigurationException $error) {
                $this->assertStringContainsString('pass amounts and decimals as strings', $error->getMessage(), $rejected->name);
            }
        }
    }

    public function testPhpArraysListsMapsAndTheEmptyObject(): void
    {
        $this->assertSame('[]', ArgumentsDigest::canonicalJson([]));
        $this->assertSame('{}', ArgumentsDigest::canonicalJson(new \stdClass()));
        $this->assertSame('{}', ArgumentsDigest::canonicalJson((object) []));
        $this->assertSame('["a","b"]', ArgumentsDigest::canonicalJson(['a', 'b']));
        $this->assertSame('{"0":"a","1":"b"}', ArgumentsDigest::canonicalJson([1 => 'b', 0 => 'a']));
        $this->assertSame('{"a":[],"b":{},"c":1}', ArgumentsDigest::canonicalJson(['c' => 1, 'b' => new \stdClass(), 'a' => []]));
        $this->assertSame(
            ArgumentsDigest::of(['b' => 1, 'a' => 'x']),
            ArgumentsDigest::of(json_decode('{"a":"x","b":1}'))
        );
    }

    public function testEquivalentJsonTextsGiveTheSameDigest(): void
    {
        $suite = self::suite();
        if ($suite === null) {
            $this->markTestSkipped('contracts/ is not in this checkout.');
        }
        $this->assertNotEmpty($suite->equivalent);
        foreach ($suite->equivalent as $equivalent) {
            $value = json_decode($equivalent->json);
            $this->assertSame($equivalent->canonical, ArgumentsDigest::canonicalJson($value), $equivalent->name);
            $this->assertSame($equivalent->digest, ArgumentsDigest::of($value), $equivalent->name);
        }
    }

    public function testWholeValuedFloatsAreIntegers(): void
    {
        $this->assertSame('{"k":1000,"m":0,"n":1}', ArgumentsDigest::canonicalJson(['n' => 1.0, 'm' => -0.0, 'k' => 1e3]));
        $this->assertSame(ArgumentsDigest::of(['n' => 1]), ArgumentsDigest::of(['n' => 1.0]));
        $this->assertSame('9007199254740991', ArgumentsDigest::canonicalJson(9007199254740991.0));
    }

    public function testRefusesFractionsLargeNumbersBadStringsAndObjectsNamingNoValue(): void
    {
        $bad = [
            ['amount' => 12.5],
            ['amount' => 0.5],
            ['n' => 9007199254740992.0],
            ['n' => 9007199254740992],
            ['n' => -9007199254740992],
            ['n' => NAN],
            ['n' => INF],
            ['s' => "\xC3\x28"],
            ['d' => new \DateTimeImmutable('@0')],
            ['o' => new \ArrayObject([])],
        ];
        foreach ($bad as $index => $value) {
            try {
                ArgumentsDigest::of($value);
                $this->fail('case ' . $index . ' must be refused.');
            } catch (ConfigurationException $error) {
                $this->assertStringContainsString('pass amounts and decimals as strings', $error->getMessage());
                $this->assertStringNotContainsString('12.5', $error->getMessage());
                $this->assertStringNotContainsString('9007199254740992', $error->getMessage());
            }
        }
    }
}

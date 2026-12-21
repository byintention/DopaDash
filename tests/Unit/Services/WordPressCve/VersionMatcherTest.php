<?php

use App\Services\WordPressCve\PluginSlug;
use App\Services\WordPressCve\VersionMatcher;
use PHPUnit\Framework\TestCase;

class VersionMatcherTest extends TestCase
{
    public function testVersionKeysNormaliseCommonPluginVersions(): void
    {
        $this->assertSame([1, 2, 3, 0, 0], VersionMatcher::versionKey('1.2.3'));
        $this->assertSame([1, 2, 3, 0, 0], VersionMatcher::versionKey('1.2.3-beta'));
        $this->assertSame([2, 0, 1, 0, 0], VersionMatcher::versionKey('2.0_1'));
    }

    public function testSatisfiesSupportsEveryOperator(): void
    {
        $this->assertTrue(VersionMatcher::satisfies('1.2.3', '1.2.4', 'lt'));
        $this->assertTrue(VersionMatcher::satisfies('1.2.4', '1.2.4', 'le'));
        $this->assertTrue(VersionMatcher::satisfies('1.2.4', '1.2.4', 'eq'));
        $this->assertTrue(VersionMatcher::satisfies('1.2.5', '1.2.4', 'ne'));
        $this->assertTrue(VersionMatcher::satisfies('1.2.5', '1.2.4', 'gt'));
        $this->assertTrue(VersionMatcher::satisfies('1.2.4', '1.2.4', 'ge'));
        $this->assertFalse(VersionMatcher::satisfies('1.2.4', '1.2.4', 'lt'));
        $this->assertTrue(VersionMatcher::satisfies('1.0.0', '', 'lt'));
    }

    public function testAffectedHonoursMaximumAndMinimumBounds(): void
    {
        $belowMax = ['max_version' => '2.0.0', 'max_operator' => 'lt'];
        $this->assertTrue(VersionMatcher::affected('1.9.9', $belowMax));
        $this->assertFalse(VersionMatcher::affected('2.0.0', $belowMax));
        $this->assertFalse(VersionMatcher::affected('', $belowMax));

        $range = [
            'min_version' => '1.0.0',
            'min_operator' => 'ge',
            'max_version' => '1.5.0',
            'max_operator' => 'le',
        ];
        $this->assertTrue(VersionMatcher::affected('1.0.0', $range));
        $this->assertTrue(VersionMatcher::affected('1.5.0', $range));
        $this->assertFalse(VersionMatcher::affected('0.9.9', $range));
        $this->assertFalse(VersionMatcher::affected('1.5.1', $range));
    }

    public function testFixHintMatchesWatcherWording(): void
    {
        $this->assertSame('no fix available', VersionMatcher::fixHint(['unfixed' => '1']));
        $this->assertSame(
            'update to 2.1.0 or newer',
            VersionMatcher::fixHint(['max_version' => '2.1.0', 'max_operator' => 'lt'])
        );
        $this->assertSame(
            'update above 2.1.0',
            VersionMatcher::fixHint(['max_version' => '2.1.0', 'max_operator' => 'le'])
        );
        $this->assertSame(
            'version range flagged, no fixed release listed',
            VersionMatcher::fixHint(['min_version' => '1.0.0'])
        );
        $this->assertSame('no fixed version known', VersionMatcher::fixHint([]));
    }

    public function testPluginSlugsAreNormalisedAndValidated(): void
    {
        $this->assertSame('akismet', PluginSlug::normalize('Akismet/akismet.php'));
        $this->assertSame('wordpress-seo', PluginSlug::normalize('wordpress-seo'));
        $this->assertNull(PluginSlug::normalize('../escape'));
        $this->assertNull(PluginSlug::normalize('bad slug'));
        $this->assertNull(PluginSlug::normalize(''));
        $this->assertNull(PluginSlug::normalize(null));
    }
}

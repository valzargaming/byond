<?php
use PHPUnit\Framework\TestCase;
use Byond\Byond;

class ByondTest extends TestCase
{
    public function testConvertToUnixFromByond()
    {
        $byondTimestamp = 123456789;
        $expectedUnixTimestamp = 946684800 + ($byondTimestamp * 0.1);
        $this->assertEquals($expectedUnixTimestamp, Byond::convertToUnixFromByond($byondTimestamp));
    }

    public function testConvertToTimestampFromByond()
    {
        $byondTimestamp = 123456789;
        $expectedTimestamp = date('c', 946684800 + (int) ($byondTimestamp * 0.1));
        $this->assertEquals($expectedTimestamp, Byond::convertToTimestampFromByond($byondTimestamp));
    }

    public function testConvertToByondFromUnix()
    {
        $unixTimestamp = time();
        $expectedByondTimestamp = round(($unixTimestamp - 946684800) * 10);
        $this->assertEquals($expectedByondTimestamp, Byond::convertToByondFromUnix($unixTimestamp));
    }

    public function testConvertToByondFromTimestamp()
    {
        $isoTimestamp = '2022-01-01T12:00:00+00:00';
        $unixTimestamp = strtotime($isoTimestamp);
        $expectedByondTimestamp = round(($unixTimestamp - 946684800) * 10);
        $this->assertEquals($expectedByondTimestamp, Byond::convertToByondFromTimestamp($isoTimestamp));
    }

    public function testConvertToByondFromInvalidTimestampThrows()
    {
        $this->expectException(\InvalidArgumentException::class);
        Byond::convertToByondFromTimestamp('not-a-timestamp');
    }

    public function testIsValidProfilePage()
    {
        $this->assertTrue(Byond::isValidProfilePage("general\n\tkey = \"Example\""));
        $this->assertFalse(Byond::isValidProfilePage('<html>Not found</html>'));
    }

    public function testParseProfileFields()
    {
        $page = implode("\n", [
            'general',
            "\tkey = \"Example User\"",
            "\tgender = \"neuter\"",
            "\tjoined = \"2020-01-15\"",
            "\tdesc = \"Says \\\"hello\\\" and uses \\\\ slash\"",
            "\thome_page = \"https://example.com/\"",
        ]);

        $this->assertEquals('Example User', Byond::parseKey($page));
        $this->assertEquals('neuter', Byond::parseGender($page));
        $this->assertEquals('2020-01-15', Byond::parseJoined($page));
        $this->assertEquals('Says "hello" and uses \\ slash', Byond::parseDesc($page));
        $this->assertEquals('https://example.com/', Byond::parseHomePage($page));
    }

    public function testParseEscapedTrailingBackslash()
    {
        $page = 'desc = "ends with backslash\\\\"';
        $this->assertEquals('ends with backslash\\', Byond::parseDesc($page));
    }

    public function testParseMissingAndUnterminatedFields()
    {
        $this->assertFalse(Byond::parseKey('general'));
        $this->assertFalse(Byond::parse('key = "unterminated', 'key = "'));
        $this->assertFalse(Byond::parse('desc = "trailing\\', 'desc = "'));
    }

    public function testIsValidProfilePageRequiresLineBoundary()
    {
        $this->assertTrue(Byond::isValidProfilePage('general'));
        $this->assertTrue(Byond::isValidProfilePage("general\r\n\tkey = \"Example\""));
        $this->assertFalse(Byond::isValidProfilePage('general_error'));
        $this->assertFalse(Byond::isValidProfilePage("generalized\n\tkey = \"Example\""));
    }

    public function testParsePreventsCrossFieldAndSuffixSpoofing()
    {
        $page = implode("\n", [
            'general',
            "\tfake_key = \"spoofed\"",
            "\tdesc = \"line1\n\thome_page = \\\"https://evil.example/\\\"\n\tkey = \\\"Evil\\\"\n\tline2\"",
            "\tkey = \"Real User\"",
            "\thome_page = \"https://real.example/\"",
        ]);

        $this->assertEquals('Real User', Byond::parseKey($page));
        $this->assertEquals('https://real.example/', Byond::parseHomePage($page));
        $this->assertFalse(Byond::parseKey("general\n\tdesc = \"key = \\\"Spoofed\\\"\""));
        $this->assertFalse(Byond::parseKey("general\n\tfake_key = \"Spoofed\""));
    }

    public function testBlankCkeyIsRejectedWithoutRequest()
    {
        $this->assertFalse(Byond::getProfilePage(''));
        $this->assertFalse(Byond::getProfilePage("   \t\n"));
        $this->assertFalse(Byond::bansearch_centcom(''));
        $this->assertFalse(Byond::bansearch_centcom('   '));
    }
}
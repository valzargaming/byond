<?php declare(strict_types=1);

/*
 * This file is a part of the Civ13 project.
 *
 * Copyright (c) 2024-present Valithor Obsidion <valithor@valzargaming.com>
 */

namespace Byond;

trait ByondTrait
{
    /**
     * The Unix timestamp representing the BYOND epoch.
     * The BYOND epoch is the starting point for measuring time in the BYOND game engine.
     * It is defined as January 1, 2000, 00:00:00 UTC.
     * This constant represents the BYOND epoch as a Unix timestamp.
     */
    const float|int BYOND_EPOCH_AS_UNIX_TS = 946684800;

    /**
     * The base URL for the BYOND website.
     *
     * @var string
     */
    const string BASE_URL = 'https://www.byond.com/';

    /**
     * The URL for the members section of the BYOND website.
     *
     * @var string
     */
    const string MEMBERS = self::BASE_URL . 'members/';

    /**
     * The URL for a user's profile page on the BYOND website.
     *
     * @var string
     */
    const string PROFILE = 'https://secure.byond.com/members/-/account';

    /**
     * The base URL for the CentCom server, which is a third-party service that provides information about bans and other player-related data for BYOND games.
     *
     * @var string
     */
    const string CENTCOM_URL = 'https://centcom.melonmesa.com';

    /**
     * The URL for searching bans on the CentCom server.
     *
     * @var string
     */
    const string CENTCOM_URL_BAN_SEARCH = self::CENTCOM_URL . '/ban/search/';

    /**
     * The User-Agent header to send with outbound HTTP requests.
     *
     * @var string
     */
    const string DEFAULT_USER_AGENT = 'ByondPHP/2.2 (+https://github.com/valzargaming/byond)';

    /**
     * Converts a timestamp in ISO 8601 format to a BYOND timestamp in deciseconds.
     *
     * @param string $iso_timestamp The timestamp in ISO 8601 format to convert.
     * @return float The converted BYOND timestamp in deciseconds.
     */
    public static function convertToByondFromTimestamp(string $iso_timestamp): float
    {
        $unix = strtotime($iso_timestamp);
        if ($unix === false) {
            throw new \InvalidArgumentException("Invalid ISO 8601 timestamp: {$iso_timestamp}");
        }
        return self::convertToByondFromUnix($unix);
    }

    /**
     * Converts a Unix timestamp to a BYOND timestamp in deciseconds.
     *
     * @param float|int $unix_timestamp The Unix timestamp to convert.
     * @return float The converted BYOND timestamp in deciseconds.
     */
    public static function convertToByondFromUnix(float|int $unix_timestamp): float
    {
        return round(($unix_timestamp - self::BYOND_EPOCH_AS_UNIX_TS) * 10);
    }

    /**
     * Converts a Byond timestamp to a Unix timestamp.
     *
     * @param float|int $byond_timestamp The Byond timestamp to convert.
     * @return float The converted Unix timestamp.
     */
    public static function convertToUnixFromByond(float|int $byond_timestamp): float
    {
        return ($byond_timestamp * 0.1) + self::BYOND_EPOCH_AS_UNIX_TS;
    }

    /**
     * Converts a Byond timestamp to a Unix timestamp and returns it in ISO 8601 format.
     *
     * @param float|int $byond_timestamp The Byond timestamp to convert.
     * @return string The converted timestamp in ISO 8601 format.
     */
    public static function convertToTimestampFromByond(float|int $byond_timestamp): string
    {
        return date('c', intval(self::convertToUnixFromByond($byond_timestamp)));
    }

    /**
     * Searches for a ban on the CENTCOM server using the provided ckey.
     *
     * @param string $ckey The ckey to search for.
     * @param bool $prettyprint (Optional) Whether to pretty print the JSON response. Default is true.
     * @param string $userAgent (Optional) The User-Agent header to send with the request. Default is self::DEFAULT_USER_AGENT.
     * @return string|false The JSON response as a string if successful, false otherwise.
     */
    public static function bansearch_centcom(string $ckey, bool $prettyprint = true, string $userAgent = self::DEFAULT_USER_AGENT): string|false
    {
        if (trim($ckey) === '') return false;
        $ch = curl_init(self::CENTCOM_URL_BAN_SEARCH . rawurlencode($ckey));
        if ($ch === false) return false;
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPGET => true,
            CURLOPT_USERAGENT => $userAgent,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 2,
        ];
        if (defined('CURLOPT_PROTOCOLS_STR') && defined('CURLOPT_REDIR_PROTOCOLS_STR')) {
            $options[CURLOPT_PROTOCOLS_STR] = 'http,https';
            $options[CURLOPT_REDIR_PROTOCOLS_STR] = 'http,https';
        } elseif (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
            $options[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        curl_setopt_array($ch, $options);
        $response = curl_exec($ch);
        if ($response === false) return false;
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($status < 200 || $status >= 300) return false;

        $json = json_decode($response);
        if (json_last_error() !== JSON_ERROR_NONE) return false;
        if (!$prettyprint) return $response;
        $encoded = json_encode($json, JSON_PRETTY_PRINT);
        return $encoded === false ? false : $encoded;
    }

    public static function isValidCkey(string $ckey, string $page = '', string $userAgent = self::DEFAULT_USER_AGENT): bool
    {
        if (! $page && ! $page = self::getProfilePage($ckey, $userAgent)) return false;
        return self::isValidProfilePage($page);
    }
    
    /**
     * Verifies if the profile page content is valid.
     *
     * @param string $page The profile page content.
     * @return bool True if the page is valid, false otherwise.
     */
    public static function isValidProfilePage(string $page): bool
    {
        return preg_match('/^general(?:\r?\n|$)/', $page) === 1;
    }

    /**
     * Retrieves the profile page of a user based on their ckey.
     *
     * @param string $ckey The ckey of the user.
     * @param string $userAgent (Optional) The User-Agent header to send with the request. Default is self::DEFAULT_USER_AGENT.
     * @return string|false The profile page content as a string, or false if the page couldn't be retrieved.
     */
    public static function getProfilePage(string $ckey, string $userAgent = self::DEFAULT_USER_AGENT): string|false 
    {
        if (trim($ckey) === '') return false;
        $ch = curl_init(self::MEMBERS . rawurlencode($ckey) . '?format=text');
        if ($ch === false) return false;
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPGET => true,
            CURLOPT_USERAGENT => $userAgent,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 2,
        ];
        if (defined('CURLOPT_PROTOCOLS_STR') && defined('CURLOPT_REDIR_PROTOCOLS_STR')) {
            $options[CURLOPT_PROTOCOLS_STR] = 'http,https';
            $options[CURLOPT_REDIR_PROTOCOLS_STR] = 'http,https';
        } elseif (defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
            $options[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        curl_setopt_array($ch, $options);
        $response = curl_exec($ch);
        if ($response === false) return false;
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($status < 200 || $status >= 300) return false;
        return $response;
    }

    /**
     * Retrieves the "key" field for a player based on their ckey.
     *
     * @param string $ckey The ckey of the player.
     * @param string $userAgent (Optional) The User-Agent header to send with the request. Default is self::DEFAULT_USER_AGENT.
     * @return string|false The key for the player, or false if it cannot be retrieved.
     */
    public static function getKey(string $ckey, string $userAgent = self::DEFAULT_USER_AGENT): string|false
    {
        return ($page = self::getProfilePage($ckey, $userAgent)) ? self::parseKey($page) : false;
    }

    /**
     * Retrieves the "gender" field for a player based on their ckey.
     *
     * @param string $ckey The ckey of the player.
     * @param string $userAgent (Optional) The User-Agent header to send with the request. Default is self::DEFAULT_USER_AGENT.
     * @return string|false The gender for the player, or false if it cannot be retrieved.
     */
    public static function getGender(string $ckey, string $userAgent = self::DEFAULT_USER_AGENT): string|false
    {
        return ($page = self::getProfilePage($ckey, $userAgent)) ? self::parseGender($page) : false;
    }

    /**
     * Retrieves the "joined" field for a player based on their ckey.
     *
     * @param string $ckey The ckey of the player.
     * @param string $userAgent (Optional) The User-Agent header to send with the request. Default is self::DEFAULT_USER_AGENT.
     * @return string|false The joined date for the player, or false if it cannot be retrieved.
     */
    public static function getJoined(string $ckey, string $userAgent = self::DEFAULT_USER_AGENT): string|false
    {
        return ($page = self::getProfilePage($ckey, $userAgent)) ? self::parseJoined($page) : false;
    }

    /**
     * Retrieves the "description" field for a player based on their ckey.
     *
     * @param string $ckey The ckey of the player.
     * @param string $userAgent (Optional) The User-Agent header to send with the request. Default is self::DEFAULT_USER_AGENT.
     * @return string|false The desc for the player, or false if it cannot be retrieved.
     */
    public static function getDesc(string $ckey, string $userAgent = self::DEFAULT_USER_AGENT): string|false
    {
        return ($page = self::getProfilePage($ckey, $userAgent)) ? self::parseDesc($page) : false;
    }

    /**
     * Retrieves the "home_page" field for a player based on their ckey.
     *
     * @param string $ckey The ckey of the player.
     * @param string $userAgent (Optional) The User-Agent header to send with the request. Default is self::DEFAULT_USER_AGENT.
     * @return string|false The home_page for the player, or false if it cannot be retrieved.
     */
    public static function getHomePage(string $ckey, string $userAgent = self::DEFAULT_USER_AGENT): string|false
    {
        return ($page = self::getProfilePage($ckey, $userAgent)) ? self::parseHomePage($page) : false;
    }

    /**
     * Parses the "key" field from the Byond page.
     *
     * @param string $page The Byond page content.
     * @return string|false The key for the player, or false if it cannot be retrieved.
     */
    public static function parseKey(string $page): string|false
    {
        return self::parse($page, 'key = "');
    }

    /**
     * Parses the "gender" field from a Byond page.
     *
     * @param string $page The Byond page content.
     * @return string|false The gender of the player, or false if it cannot be retrieved.
     */
    public static function parseGender(string $page): string|false
    {
        return self::parse($page, 'gender = "');
    }

    /**
     * Parses the "joined" field from a Byond page.
     *
     * @param string $page The Byond page content.
     * @return string|false The joined for of the player, or false if it cannot be retrieved.
     */
    public static function parseJoined(string $page): string|false
    {
        return self::parse($page, 'joined = "');
    }

    /**
     * Parses the "desc" field from a Byond page.
     * This field is manually set by the player.
     *
     * @param string $page The Byond page content.
     * @return string|false The description for the player, or false if it cannot be retrieved.
     */
    public static function parseDesc(string $page): string|false
    {
        return self::parse($page, 'desc = "');
    }

    /**
     * Parses the "home_page" field from a Byond page.
     * This field is manually set by the player.
     *
     * @param string $page The Byond page content.
     * @return string|false The home page URL for the player, or false if not found.
     */
    public static function parseHomePage(string $page): string|false
    {
        return self::parse($page, 'home_page = "');
    }

    /**
     * Parses a field from a given page using a search string.
     *
     * @param string $page The page content to search in.
     * @param string $search_string The string to search for in the page.
     * @return string|false The parsed field if found, or false if not found.
     */
    public static function parse(string $page, string $search_string): string|false
    {
        if ($search_string === '') return false;
        $length = strlen($page);
        $searchLen = strlen($search_string);
        $atLineStart = true;
        $inQuote = false;
        $i = 0;

        while ($i < $length) {
            if (!$inQuote && $atLineStart) {
                while ($i < $length && ($page[$i] === ' ' || $page[$i] === "\t")) {
                    $i++;
                }
                if ($i + $searchLen <= $length && substr_compare($page, $search_string, $i, $searchLen) === 0) {
                    $i += $searchLen;
                    $result = '';
                    while ($i < $length) {
                        $ch = $page[$i];
                        if ($ch === '\\') {
                            if ($i + 1 >= $length) return false;
                            $result .= $page[++$i];
                            $i++;
                            continue;
                        }
                        if ($ch === '"') return $result;
                        $result .= $ch;
                        $i++;
                    }
                    return false;
                }
                $atLineStart = false;
                continue;
            }

            $ch = $page[$i];
            if ($inQuote) {
                if ($ch === '\\') {
                    $i += 2;
                    continue;
                }
                if ($ch === '"') {
                    $inQuote = false;
                }
            } elseif ($ch === '"') {
                $inQuote = true;
            } elseif ($ch === "\n" || $ch === "\r") {
                $atLineStart = true;
            }
            $i++;
        }

        return false;
    }
}
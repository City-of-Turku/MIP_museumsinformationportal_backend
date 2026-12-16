<?php
namespace App\Integrations;

use GuzzleHttp\Client;
use Exception;
use Throwable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/*
 * Nimistö code lists as arrays: code => [lang => label].
 * Live source -> last good copy -> bundled file in resources/codelists.
 */
class NimistoKoodistot {

	const FRESH_SECONDS = 86400;
	const BACKOFF_SECONDS = 900;
	const CONNECT_TIMEOUT = 5;
	const TIMEOUT = 10;
	const CACHE_PREFIX = 'nimisto_koodisto.';

	const XSD_LANGS = ['fin' => 'fi', 'swe' => 'sv', 'eng' => 'en'];
	const KUNTA_LANGS = ['fi', 'sv', 'en', 'se', 'smn', 'sms'];

	public static function kunnat() {
		return self::resolve('kunnat', config('app.mml_municipality_codes'));
	}

	public static function paikkatyypit() {
		return self::resolve('paikkatyypit', config('app.mml_placetype_codes'));
	}

	private static function resolve($name, $url) {
		if (empty($url)) {
			return self::bundled($name);
		}

		try {
			$key = self::CACHE_PREFIX . $name;
			$lastGood = Cache::get($key . '.last_good');
			$lastGood = is_array($lastGood) && !empty($lastGood) ? $lastGood : null;

			if ($lastGood && Cache::has($key . '.fresh')) {
				return $lastGood;
			}
			if (Cache::has($key . '.backoff')) {
				return $lastGood ?? self::bundled($name);
			}

			try {
				$list = $name === 'kunnat' ? self::fetchKunnat($url) : self::parsePaikkatyypit(self::download($url));
				self::validate($list);
			} catch (Throwable $e) {
				self::warn($name, $url, $e);
				Cache::put($key . '.backoff', true, self::BACKOFF_SECONDS);
				return $lastGood ?? self::bundled($name);
			}

			Cache::forever($key . '.last_good', $list);
			Cache::put($key . '.fresh', true, self::FRESH_SECONDS);
			return $list;
		} catch (Throwable $e) {
			self::warn($name, $url, $e);
			return self::bundled($name);
		}
	}

	/*
	 * Scheme URL -> VALID version -> its codes.
	 */
	private static function fetchKunnat($schemeUrl) {
		$scheme = json_decode(self::download($schemeUrl, 'application/json'), true);
		if (!is_array($scheme)) {
			throw new Exception('Scheme response is not JSON');
		}

		$versions = isset($scheme['allVersions']) && is_array($scheme['allVersions']) ? $scheme['allVersions'] : [];
		$valid = array_values(array_filter($versions, function($v) {
			return isset($v['status']) && $v['status'] === 'VALID';
		}));

		$version = null;
		if (!empty($valid)) {
			usort($valid, function($a, $b) {
				return strcmp((string)($b['startDate'] ?? ''), (string)($a['startDate'] ?? ''));
			});
			$version = $valid[0];
		} else if (isset($scheme['lastCodeschemeId'])) {
			foreach ($versions as $v) {
				if (isset($v['id']) && $v['id'] === $scheme['lastCodeschemeId']) {
					$version = $v;
				}
			}
		}
		if (empty($version['codeValue'])) {
			throw new Exception('No usable version in allVersions');
		}

		$pos = strpos($schemeUrl, '/codeschemes/');
		if ($pos === false) {
			throw new Exception('URL has no /codeschemes/');
		}
		$codesUrl = substr($schemeUrl, 0, $pos + strlen('/codeschemes/')) . rawurlencode($version['codeValue']) . '/codes/';

		return self::parseKunnat(self::download($codesUrl, 'application/json'));
	}

	private static function download($url, $accept = '*/*') {
		$client = new Client(['connect_timeout' => self::CONNECT_TIMEOUT, 'timeout' => self::TIMEOUT]);
		$res = $client->request('GET', $url, [
			'http_errors' => false,
			'headers' => ['Accept' => $accept]
		]);
		if ($res->getStatusCode() != 200) {
			throw new Exception('GET ' . $url . ' returned ' . $res->getStatusCode() . ' ' . $res->getReasonPhrase());
		}
		return (string)$res->getBody();
	}

	private static function parseKunnat($raw) {
		$data = json_decode($raw, true);
		if (!is_array($data) || !isset($data['results']) || !is_array($data['results'])) {
			throw new Exception('Codes response has no results');
		}
		$total = $data['meta']['totalResults'] ?? null;
		if ((int)$total !== count($data['results'])) {
			throw new Exception('totalResults ' . var_export($total, true) . ' but ' . count($data['results']) . ' results');
		}

		$list = [];
		foreach ($data['results'] as $code) {
			if (!isset($code['codeValue']) || $code['codeValue'] === '') {
				throw new Exception('Code without codeValue');
			}
			$labels = [];
			foreach (self::KUNTA_LANGS as $lang) {
				if (isset($code['prefLabel'][$lang]) && is_string($code['prefLabel'][$lang])) {
					$labels[$lang] = $code['prefLabel'][$lang];
				}
			}
			$list[(string)$code['codeValue']] = $labels;
		}
		return $list;
	}

	private static function parsePaikkatyypit($raw) {
		$xs = 'http://www.w3.org/2001/XMLSchema';
		$xmlNs = 'http://www.w3.org/XML/1998/namespace';

		$schema = new \SimpleXMLElement($raw);
		$list = [];
		foreach ($schema->children($xs)->simpleType->children($xs)->restriction->children($xs)->enumeration as $enum) {
			$labels = [];
			foreach ($enum->children($xs)->annotation->children($xs)->documentation as $doc) {
				$lang = (string)$doc->attributes($xmlNs)['lang'];
				if (isset(self::XSD_LANGS[$lang])) {
					$labels[self::XSD_LANGS[$lang]] = (string)$doc;
				}
			}
			$code = (string)$enum->attributes()['value'];
			if ($code === '') {
				throw new Exception('Enumeration without value');
			}
			$list[$code] = $labels;
		}
		return $list;
	}

	private static function validate($list) {
		if (empty($list)) {
			throw new Exception('List is empty');
		}
		foreach ($list as $code => $labels) {
			if (!isset($labels['fi']) || $labels['fi'] === '') {
				throw new Exception('Code ' . $code . ' has no fi label');
			}
		}
	}

	private static function bundled($name) {
		try {
			if ($name === 'kunnat') {
				$list = self::parseKunnat(file_get_contents(resource_path('codelists/kunnat.json')));
			} else {
				$list = self::parsePaikkatyypit(file_get_contents(resource_path('codelists/paikkatyypit.xsd')));
			}
			self::validate($list);
			return $list;
		} catch (Throwable $e) {
			self::warn($name, 'bundled', $e);
			return [];
		}
	}

	private static function warn($name, $source, Throwable $e) {
		try {
			Log::channel('mml')->warning('Nimistö code list ' . $name . ' (' . $source . '): ' . $e->getMessage());
		} catch (Throwable $ignored) {
		}
	}
}

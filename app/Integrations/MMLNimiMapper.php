<?php
namespace App\Integrations;

class MMLNimiMapper {

	/*
	 * Return the kunta nimi (e.g. Turku) for the given code (e.g. 853), "" if not found.
	 * $kunnat comes from NimistoKoodistot::kunnat().
	 */
	public static function mapKuntaValue($value, $kunnat) {
		return self::finnishLabel($value, $kunnat);
	}

	/*
	 * Return the paikkatyyppi nimi (e.g. Kunta) for the given code (e.g. 4010125), "" if not found.
	 * $paikkatyypit comes from NimistoKoodistot::paikkatyypit().
	 */
	public static function mapPaikkatyyppiValue($value, $paikkatyypit) {
		return self::finnishLabel($value, $paikkatyypit);
	}

	/*
	 * Return the kunta code for a name in any language, "" if not found.
	 * Each half of an "A - B" label also matches (e.g. Maarianhamina - Mariehamn).
	 */
	public static function mapKuntaNameToValue($value, $kunnat) {
		$value = ucfirst((string)$value);
		if ($value === '') {
			return "";
		}

		foreach ($kunnat as $code => $labels) {
			foreach ($labels as $label) {
				if ($label === $value || in_array($value, array_map('trim', explode(' - ', $label)), true)) {
					return (string)$code;
				}
			}
		}
		return "";
	}

	private static function finnishLabel($code, $list) {
		$code = (string)$code;
		return isset($list[$code]['fi']) ? $list[$code]['fi'] : "";
	}



}
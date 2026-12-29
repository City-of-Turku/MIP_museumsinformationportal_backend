<?php

namespace App\Http\Controllers;

use App\WmsRajapinta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class KarttaController extends Controller {
	public function proxy($taso, Request $request) {
	    $client = new Client ();
		
		$username = config('app.mml_wmts_username');
		$pass = config('app.mml_wmts_password');
		
		/*
		 * Get the query from the request. Contains the parameters set automatically by OpenLayers.
		 */
		$params = array ();
		
		foreach ( $request->input () as $key => $value ) {
			$params [$key] = $value;
		}
		
		/*
		 * Get the correct url for the layer
		 */		
		switch ($taso) {
			case 'maastokartta':
			case 'taustakartta':
			case 'ortokuva':
			case 'korkeusmalli_vinovalo':
			case 'korkeusmalli_korkeusvyohyke':
				$url = config('app.mml_maastokartat_url');
				break;
			case 'kiinteistotunnukset':
			case 'kiinteistojaotus':
				$url = config('app.mml_kiinteistokartat_url');
				break;
			case 'kuntarajat':
			case 'korkeus':
			case 'rakennukset':
			case 'TM35_lehtijako':
			case 'osoitteet':
			case 'paikannimet':
				$url = config('app.mml_teemakartat_url');
				break;
		}		
		
		
		/*
		 * Make the request.
		 * Catch ClientExceptions to avoid 404 responses filling the logs.
		 */
		try {
    		$res = $client->request ( 'GET', $url, [ 
    				'query' => $params,
    				'auth' => [ 
    						$username,
    						$pass 
    				] 
    		] );
		} catch(ClientException $e) {
		    // A GuzzleHttp\Exception\ClientException is thrown for 400 level errors
		    return response('', 404);
		}
		
		return response ( $res->getBody () );
	}
	
	public function featureInfoProxy(Request $request) {
		$client = new Client ();
		
		$url = $request->input('featureinfourl');
		
		if (!$this->isWmsUrl($url)) {
			return response()->json(['message' => Lang::get('validation.custom.user_input_validation_failed')], 400);
		}
		
		$host = strtolower(parse_url($url, PHP_URL_HOST));
				
		/*
		 * Make the request
		 */
		$res = $client->request ( 'GET', $url, [
				'allow_redirects' => [
						'on_redirect' => function ($req, $redirect, $uri) use ($host) {
							if (strtolower($uri->getHost()) !== $host) {
								throw new BadRequestHttpException('Redirect to another host refused');
							}
						}
				]
		] );
		
		$jsonData = ['data' => "'" . $res->getBody() . "'"];
		
		return response()->json($jsonData, 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
	}
	
	/*
	 * True if the url (without the query) is one of the WMS rows in wms_rajapinta
	 */
	private function isWmsUrl($url) {
		$base = $this->urlBase($url);
		if ($base === null) {
			return false;
		}
		
		// url is text[], returned as "{https://...}"
		foreach (WmsRajapinta::where('tyyppi', 'WMS')->pluck('url') as $wmsUrl) {
			if ($this->urlBase(trim($wmsUrl, '{}')) === $base) {
				return true;
			}
		}
		return false;
	}
	
	/*
	 * Scheme, host, port and path of the url, null if not an acceptable http(s) url
	 */
	private function urlBase($url) {
		$parts = is_string($url) ? parse_url($url) : false;
		if (!$parts || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
			return null;
		}
		
		$scheme = strtolower($parts['scheme'] ?? '');
		if (!in_array($scheme, ['http', 'https'], true)) {
			return null;
		}
		
		return [$scheme, strtolower($parts['host']), $parts['port'] ?? null, $parts['path'] ?? ''];
	}
}


<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Exception;

class KayttoohjeController extends Controller {
	
	public static function getKayttoohje(Request $request) {			
		
		$url = config('app.mip_kayttoohje_url');
		
		$client = new \GuzzleHttp\Client();
		$res = $client->request("GET", $url);
		
		if ($res->getStatusCode()!="200") {
			throw new Exception("Getting report file failed: ".$res->getStatusCode()." : ".$res->getReasonPhrase());
		}
		
		return response((string) $res->getBody(), 200, [
			'Content-Type' => 'application/pdf',
			'Content-Disposition' => 'attachment; filename="ohje.pdf"',
		]);
	}	
}
<?php

namespace App\Http\Controllers;

use App\Kayttaja;
use App\Library\String\MipJson;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Exception;

class VapaatekstihakuController extends Controller {

    /*
     * Hakuindeksin (search_index) item_type => domain ja katseluoikeus.
     * Uusi entiteetti lisätään hakuun lisäämällä tähän yksi rivi.
     */
    private const ITEM_TYPES = [
        'kiinteisto'   => ['domain' => 'RAK', 'permission' => 'rakennusinventointi.kiinteisto.katselu'],
        'alue'         => ['domain' => 'RAK', 'permission' => 'rakennusinventointi.alue.katselu'],
        'arvoalue'     => ['domain' => 'RAK', 'permission' => 'rakennusinventointi.arvoalue.katselu'],
        'rakennus'     => ['domain' => 'RAK', 'permission' => 'rakennusinventointi.rakennus.katselu'],
        'ark_kohde'    => ['domain' => 'ARK', 'permission' => 'arkeologia.ark_kohde.katselu'],
        'ark_tutkimus' => ['domain' => 'ARK', 'permission' => 'arkeologia.ark_tutkimus.katselu'],
        'ark_loyto'    => ['domain' => 'ARK', 'permission' => 'arkeologia.ark_loyto.katselu'],
        'kuva'         => ['domain' => 'RAK', 'permission' => 'rakennusinventointi.kuva.katselu'],
        'tiedosto'     => ['domain' => 'RAK', 'permission' => 'rakennusinventointi.tiedosto.katselu'],
        // ARK-kuville ja -tiedostoille ei ole omaa riviä jarjestelma_roolit-taulussa
        'ark_kuva'     => ['domain' => 'ARK', 'permission' => 'arkeologia.ark_tutkimus.katselu'],
        'ark_tiedosto' => ['domain' => 'ARK', 'permission' => 'arkeologia.ark_tutkimus.katselu'],
    ];

    /*
     * jarjestys-parametri => search_index-sarake. Muita arvoja ei viedä SQL:ään.
     */
    private const JARJESTYS = [
        'nimi'  => 'title',
        'kunta' => 'kunta',
    ];

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request) {

        try {
            $rivi = (isset($request->rivi) && is_numeric($request->rivi)) ? max(0, (int) $request->rivi) : 0;
            $riveja = (isset($request->rivit) && is_numeric($request->rivit)) ? max(0, (int) $request->rivit) : 100;

            $hakusana = $request->input("hakusana");
            $hakusana = is_string($hakusana) ? trim($hakusana) : "";

            $allowed_types = $this->getAllowedItemTypes($request->input("tyypit"));

            $jarjestys = $request->input("jarjestys");
            $jarjestys_sarake = (is_string($jarjestys) && isset(self::JARJESTYS[$jarjestys])) ? self::JARJESTYS[$jarjestys] : null;
            $jarjestys_suunta = ($request->input("jarjestys_suunta") === "laskeva") ? "DESC" : "ASC";

            $entities = [];
            $total_count = 0;

            if($hakusana !== "" && count($allowed_types) > 0) {
                $type_placeholders = implode(",", array_fill(0, count($allowed_types), "?"));

                if($jarjestys_sarake !== null) {
                    // Tyhjät ja puuttuvat arvot viimeiseksi kumpaankin suuntaan.
                    $order_by = "lower(nullif(trim(" . $jarjestys_sarake . "), '')) " . $jarjestys_suunta . " NULLS LAST";
                    $order_bindings = [];
                } else {
                    // Tunnisteet (esim. luettelointinumero) pilkkoutuvat useaksi hakusanaksi, joten
                    // tarkka osuma otsikkoon tai omaan tunnukseen nostetaan ensimmäiseksi.
                    // Löydön otsikko on tutkimuksen nimi ja kuvien ja tiedostojen otsikot toistavat usein
                    // emon nimeä, joten niitä ei lasketa. Rakennuksen tunnus on kiinteistön, joten sitä ei lasketa.
                    $order_by = "CASE WHEN (item_type NOT IN ('ark_loyto', 'kuva', 'ark_kuva', 'tiedosto', 'ark_tiedosto')
                                            AND lower(trim(title)) = lower(?))
                                        OR (item_type <> 'rakennus' AND lower(trim(tunnus)) = lower(?))
                                      THEN 0 ELSE 1 END";
                    $order_bindings = [$hakusana, $hakusana];
                }

                $sql = "SELECT source_id AS id, item_type, domain, title, tunnus, kunta,
                               ts_rank(search_vector, q, 1) AS rank,
                               count(*) OVER () AS total_count
                        FROM search_index, plainto_tsquery('finnish', ?) q
                        WHERE search_vector @@ q
                          AND item_type IN (" . $type_placeholders . ")
                        ORDER BY " . $order_by . ",
                                 rank DESC, global_id
                        LIMIT ? OFFSET ?";

                $bindings = array_merge([$hakusana], $allowed_types, $order_bindings, [$riveja, $rivi]);

                foreach(DB::select($sql, $bindings) as $row) {
                    $total_count = (int) $row->total_count;
                    $entities[] = [
                        'id'        => (int) $row->id,
                        'item_type' => $row->item_type,
                        'domain'    => $row->domain,
                        'title'     => $row->title,
                        'tunnus'    => $this->emptyToNull($row->tunnus),
                        'kunta'     => $this->emptyToNull($row->kunta),
                        'rank'      => (float) $row->rank,
                    ];
                }
            }

            MipJson::setGeoJsonFeature();
            MipJson::setData($entities, count($entities), $total_count);
            MipJson::addMessage(Lang::get('vapaatekstihaku.found_count', ["count" => $total_count]));
        } catch(Exception $e) {
            MipJson::setGeoJsonFeature();
            MipJson::setResponseStatus(Response::HTTP_INTERNAL_SERVER_ERROR);
            MipJson::addMessage(Lang::get('vapaatekstihaku.search_failed'));
        }

        return MipJson::getJson();
    }

    /**
     * Palauttaa tyypit-parametrin (esim. "kiinteisto,ark_kuva") item_typet, joihin käyttäjällä
     * on katseluoikeus. Tuntemattomat arvot ohitetaan. Oletuksena kaikki tyypit.
     *
     * @return array
     */
    private function getAllowedItemTypes($tyypit) {
        $requested = null;
        if(is_string($tyypit) && trim($tyypit) !== "") {
            $requested = array_map(function($tyyppi) {
                return mb_strtolower(trim($tyyppi));
            }, explode(",", $tyypit));
        }

        $allowed = [];
        foreach(self::ITEM_TYPES as $item_type => $config) {
            if(($requested === null || in_array($item_type, $requested, true)) && Kayttaja::hasPermission($config['permission'])) {
                $allowed[] = $item_type;
            }
        }

        return $allowed;
    }

    /**
     * Palauttaa null, jos arvo on tyhjä tai pelkkää välilyöntiä.
     *
     * @return string|null
     */
    private function emptyToNull($value) {
        return ($value === null || trim($value) === "") ? null : $value;
    }
}

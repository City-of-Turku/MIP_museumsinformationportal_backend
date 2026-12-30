<?php

namespace App\Ark;

use App\Library\Gis\MipGis;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Kayttaja;
/**
 * Tutkimus.
 *
 */
class Tutkimus extends Model
{
    use SoftDeletes;

    protected $table = "ark_tutkimus";

    protected $fillable = array(
        'ark_tutkimuslaji_id', 'nimi', 'tutkimuksen_lyhenne', 'rahoittaja', 'alkupvm', 'loppupvm', 'kenttatyo_alkupvm', 'kenttatyo_loppupvm',
        'loyto_paanumero', 'nayte_paanumero', 'digikuva_paanumero', 'mustavalko_paanumero', 'dia_paanumero', 'valmis', 'julkinen',
        'katuosoite', 'katunumero', 'postinumero', 'kl_koodi', 'tiivistelma', 'ark_loyto_kokoelmalaji_id',
        'ark_raportti_kokoelmalaji_id', 'ark_kartta_kokoelmalaji_id', 'ark_valokuva_kokoelmalaji_id', 'ark_nayte_kokoelmalaji_id',
        'muokattu', 'muokkaaja', 'lisatiedot', 'kenttatyojohtaja', 'toimeksiantaja', 'kuvaus', 'km_paanumerot_ja_diaarnum'
    );

    /*
     * Aikaleimat päivitetään automaattisesti by Laravel
     */
    public $timestamps = true;

    const CREATED_AT 		= 'luotu';
    const UPDATED_AT 		= 'muokattu';
    const DELETED_AT 		= "poistettu";

    const CREATED_BY		= 'luoja';
    const UPDATED_BY		= 'muokkaaja';
    const DELETED_BY		= 'poistaja';

    /**
     * Haku id:n mukaan.
     */
    public static function getSingle($id) {
        return self::select('ark_tutkimus.*')->where('id', '=', $id);
    }

    /**
     * Kaikkien haku - Rajoitetaan katselijoiden näkemät rivit suoraan
     */
    public static function getAll() {
    	if(Auth::user()->ark_rooli == 'katselija') {
    		return self::query()->withKatselija(Auth::user()->id);
    	} else {
    		return self::select('ark_tutkimus.*');
    	}
    }
    /**
     * Sama metodi kuin staattinen getAllForKatselija, mutta voidaan käyttää
     * yhdessä eri hakuehtojen kanssa esimerkiksi TutkimusControllerissa.
     */
    public function scopeWithKatselija($query, $kayttaja_id) {
        return $query->where('ark_tutkimus.valmis', '=', true)
        ->where('ark_tutkimus.julkinen', '=', true)
        ->orWhereIn('ark_tutkimus.id', function($q) use($kayttaja_id) {
            $q->select('ark_tutkimus_id')
            ->from ('ark_tutkimus_kayttaja')
            ->where(function($query) use($kayttaja_id) {
                return $query->where('ark_tutkimus_kayttaja.kayttaja_id', $kayttaja_id)
                ->whereNull('ark_tutkimus_kayttaja.poistettu');
            });
        });
    }

    /**
     * Kaikkien haku katselijalle. Eli palauttaa ainoastaan sellaiset, joihin katselijalla on oikeus.
     * Katselijalla on oikeus tutkimuksiin jotka ovat valmiita ja julkisia TAI katselija-käyttäjälle
     * on erikseen annettu tutkimukseen oikeus.
     *
     * DEPRECATED: Tech upgraden yhteydessä.
     */
    public static function getAllForKatselija($kayttaja_id) {
    	return self::select('ark_tutkimus.*')
	    	->where('ark_tutkimus.valmis', '=', true)
	    	->where('ark_tutkimus.julkinen', '=', true)
    		->orWhereIn('ark_tutkimus.id', function($q) use($kayttaja_id) {
    		$q->select('ark_tutkimus_id')
    			->from ('ark_tutkimus_kayttaja')
    				->where(function($query) use($kayttaja_id) {
    				return $query->where('ark_tutkimus_kayttaja.kayttaja_id', $kayttaja_id)
    						->whereNull('ark_tutkimus_kayttaja.poistettu');
    			});
    		});
    }

    /**
     * Palauttaa tutkimusten id-listan joihin katselijalla on oikeus.
     */
    public static function getAllIdsForKatselija($kayttaja_id) {
        return self::select('ark_tutkimus.id')
        ->where('ark_tutkimus.valmis', '=', true)
        ->where('ark_tutkimus.julkinen', '=', true)
        ->orWhereIn('ark_tutkimus.id', function($q) use($kayttaja_id) {
            $q->select('ark_tutkimus_id')
            ->from ('ark_tutkimus_kayttaja')
            ->where(function($query) use($kayttaja_id) {
                return $query->where('ark_tutkimus_kayttaja.kayttaja_id', $kayttaja_id)
                ->whereNull('ark_tutkimus_kayttaja.poistettu');
            });
        });
    }

    /**
     * Palauttaa tutkimusten id-listan joihin katselija on liitetty käyttäjänä.
     */
    public static function getAllIdsForKatselijaAsUser($kayttaja_id) {
        return self::select('ark_tutkimus.id')
        ->whereIn('ark_tutkimus.id', function($q) use($kayttaja_id) {
            $q->select('ark_tutkimus_id')
            ->from ('ark_tutkimus_kayttaja')
            ->where(function($query) use($kayttaja_id) {
                return $query->where('ark_tutkimus_kayttaja.kayttaja_id', $kayttaja_id)
                ->whereNull('ark_tutkimus_kayttaja.poistettu');
            });
        });
    }

    /**
     * Suodatukset
     */

    /*
     * Tutkimustyypillä haku
     */
    public function scopeWithTutkimuslajit($query, $keyword){
        return $query->whereIn('ark_tutkimus.ark_tutkimuslaji_id', explode(',', $keyword));
    }

    /*
     * Kenttätyön aikavälillä haku vuosien mukaan.
     */
    public function scopeWithKenttatyoAikajakso($query, $alkuvuosi, $paatosvuosi) {
        if($alkuvuosi  && $paatosvuosi){
            $query->whereYear('ark_tutkimus.kenttatyo_alkupvm', '>=', $alkuvuosi)
            ->whereYear('ark_tutkimus.kenttatyo_alkupvm', '<=', $paatosvuosi)
            ->whereYear('ark_tutkimus.kenttatyo_loppupvm', '>=', $alkuvuosi)
            ->whereYear('ark_tutkimus.kenttatyo_loppupvm', '<=', $paatosvuosi);
        }
        return $query;
    }

    /*
     * Tutkimukseen liitetyn tutkijan haku
     */
    public function scopeWithTutkija($query, $keyword) {
        return $query->whereIn('ark_tutkimus.id', function($q) use ($keyword) {
            $q->select('ark_tutkimus_id')
            ->from('ark_tutkimus_kayttaja')
            ->where('kayttaja_id', '=', $keyword)
            ->whereNull('poistettu');
        });
    }

    /*
     * Kuva-suodatin tutkimuksen ikkunan mukaan: tutkimuksen kuvat tutkimusnäkymän rajauksin.
     */
    public function scopeWithKuva($query, $valinta) {
        return ArkKuva::lisaaKuvaSuodatin($query, $valinta, function($q) {
            $q->whereColumn('ark_kuva.ark_tutkimus_id', 'ark_tutkimus.id');
            ArkKuva::lisaaTutkimusnakymanEhdot($q);
        });
    }

    // Rivimäärän rajoitus
    public function scopeWithLimit($query, $start_row, $row_count) {
        return $query->skip($start_row)->take($row_count);
    }

    /**
     * Limit results to only for area of given bounding box
     *
     * @param  $query
     * @param String $bbox The bounding box value (21.900000 60.910000,22.000000 61.000000)
     * @author
     * @version 1.0
     * @since 1.0
     */
    public function scopeWithBoundingBox($query, $bbox) {
    //Log::debug("withBoundingBox");
    //Log::debug($bbox);

        return $query->whereExists(function($q) use ($bbox) {
            $q->select(DB::raw(1))
            ->from('ark_tutkimusalue')
            ->whereColumn('ark_tutkimusalue.ark_tutkimus_id', 'ark_tutkimus.id')
            ->whereNull('ark_tutkimusalue.poistettu')
            ->whereRaw(MipGis::getGeometryFieldBoundingBoxQueryWhereStringFromAreaAndPoint("ark_tutkimusalue.sijainti", "ark_tutkimusalue.sijainti_piste", $bbox));
        });
    }

    public function scopeWithPolygon($query, $polygon) {
        return $query->whereExists(function($q) use ($polygon) {
            $q->select(DB::raw(1))
            ->from('ark_tutkimusalue')
            ->whereColumn('ark_tutkimusalue.ark_tutkimus_id', 'ark_tutkimus.id')
            ->whereNull('ark_tutkimusalue.poistettu')
            ->whereRaw(MipGis::getGeometryFieldPolygonQueryWhereString($polygon, "ark_tutkimusalue.sijainti", "ark_tutkimusalue.sijainti_piste"));
        });
    }

    /**
     * Relaatiot
     */
    public function tutkimuslaji() {
        return $this->belongsTo('App\Ark\Tutkimuslaji', 'ark_tutkimuslaji_id');
    }

    public function loytoKokoelmalaji() {
        return $this->belongsTo('App\Ark\Kokoelmalaji', 'ark_loyto_kokoelmalaji_id');
    }
    public function raporttiKokoelmalaji() {
        return $this->belongsTo('App\Ark\Kokoelmalaji', 'ark_raportti_kokoelmalaji_id');
    }
    public function karttaKokoelmalaji() {
        return $this->belongsTo('App\Ark\Kokoelmalaji', 'ark_kartta_kokoelmalaji_id');
    }
    public function valokuvaKokoelmalaji() {
        return $this->belongsTo('App\Ark\Kokoelmalaji', 'ark_valokuva_kokoelmalaji_id');
    }
    public function nayteKokoelmalaji() {
        return $this->belongsTo('App\Ark\Kokoelmalaji', 'ark_nayte_kokoelmalaji_id');
    }

    public function tutkimusalueet() {
    	return $this->hasMany('App\Ark\Tutkimusalue', 'ark_tutkimus_id');
    }

    public function luoja() {
        return $this->belongsTo('App\Kayttaja', 'luoja');
    }

    public function muokkaaja() {
        return $this->belongsTo('App\Kayttaja', 'muokkaaja');
    }

    public function poistaja() {
        return $this->belongsTo('App\Kayttaja', 'poistaja');
    }

    public function kiinteistotrakennukset() {
        return $this->hasMany('App\Ark\TutkimusKiinteistoRakennus', 'ark_tutkimus_id');
    }

    public function tutkimuskayttajat() {
    	return $this->hasMany('App\Ark\TutkimusKayttaja', 'ark_tutkimus_id')
    	->join('kayttaja', 'kayttaja.id', '=', 'ark_tutkimus_kayttaja.kayttaja_id')->whereNull('kayttaja.poistettu');
    }

    public function kunnatkylat() {
        return $this->hasMany('App\Ark\TutkimusKuntaKyla', 'ark_tutkimus_id');
    }

    public function tarkastus() {
        return $this->hasOne('App\Ark\Tarkastus', 'ark_tutkimus_id');
    }

    public function inventointiKohteet() {
        return $this->belongsToMany('App\Ark\Kohde' ,'ark_tutkimus_inv_kohteet' ,'ark_tutkimus_id' ,'ark_kohde_id')->withPivot('inventointipaiva', 'inventoija_id');
    }

    public function tutkimusraportti() {
        return $this->hasOne('App\Ark\Tutkimusraportti', 'ark_tutkimus_id');
    }

    // Linkitetyt kohteet linkitysjärjestyksessä
    public function kohteet() {
        return $this->belongsToMany('App\Ark\Kohde', 'ark_kohde_tutkimus', 'ark_tutkimus_id', 'ark_kohde_id')
            ->orderBy('ark_kohde_tutkimus.id');
    }

    // Toimiikohan ihan???
    public function kohde() {
        return $this->hasOne('App\Ark\Kohde', 'id');
    }

    /**
     * Suodatusjärjestys
     */
    public function scopeWithOrderBy($query, $jarjestys_kentta, $jarjestys_suunta, $bbox=null) {
        if ($jarjestys_kentta == "nimi") {
            return $query->orderBy("ark_tutkimus.nimi", $jarjestys_suunta)->orderBy("ark_tutkimus.id", $jarjestys_suunta);
        } elseif($jarjestys_kentta == "alkuvuosi") {
            return $query->orderBy("ark_tutkimus.kenttatyo_alkupvm", $jarjestys_suunta)->orderBy("ark_tutkimus.id", $jarjestys_suunta);
        }

        // Sijainti ei ole sijainti-kentässä, vaan ark_tutkimusalue_sijainti taulussa (mahdollisesti useita rivejä)
        if ($jarjestys_kentta == "bbox_center" && !is_null($bbox)) {
            $etaisyys_sql  = "( select ark_tutkimus_id, ";
            $etaisyys_sql .= "  min(least(".MipGis::getGeometryFieldDistanceToBoundingBoxCenterString("ark_tutkimusalue.sijainti", $bbox).", ";
            $etaisyys_sql .= "  ".MipGis::getGeometryFieldDistanceToBoundingBoxCenterString("ark_tutkimusalue.sijainti_piste", $bbox).")) as bbox_etaisyys ";
            $etaisyys_sql .= "  from ark_tutkimusalue ";
            $etaisyys_sql .= "  where poistettu is null ";
            $etaisyys_sql .= "  group by ark_tutkimus_id ";
            $etaisyys_sql .= ") as tutkimus_bbox_etaisyys ";

            $query->leftJoin(DB::raw($etaisyys_sql), 'ark_tutkimus.id', '=', 'tutkimus_bbox_etaisyys.ark_tutkimus_id');
            return $query->orderBy('tutkimus_bbox_etaisyys.bbox_etaisyys', 'asc')->orderBy('ark_tutkimus.id', 'asc');
        }

        //todo muut kentät

        return $query->orderBy("ark_tutkimus.nimi", $jarjestys_suunta)->orderBy("ark_tutkimus.id", $jarjestys_suunta);
    }

    public function kuvat($tutkimus_id) {
        return ArkKuva::on()->fromQuery("select k.*
                                            from ark_kuva k
                                            left join ark_kuva_loyto kl on kl.ark_kuva_id = k.id
                                            left join ark_kuva_yksikko ky on ky.ark_kuva_id = k.id
                                            left join ark_loyto l on l.id = kl.ark_loyto_id
                                            left join ark_tutkimusalue_yksikko ty on ty.id = l.ark_tutkimusalue_yksikko_id
                                            left join ark_tutkimusalue ta on (ta.id = ty.ark_tutkimusalue_id or ta.id = l.ark_tutkimusalue_id)
                                            left join ark_tutkimus t on t.id = ta.ark_tutkimus_id
                                            where t.id = :tId
                                            and k.poistettu is null;", array('tId' => $tutkimus_id));
    }

    //Haetaan viimeisin luettelointinumero annetun tutkimuksen kuvalle
    // Luettelointinumeron muoto (= osien määrä) selvitetään ensin, ja tämän jälkeen luettelointinumeron 
    // viimeinen osa on juokseva numero, jonka arvoon lisätään 1.
    public static function getViimeisinLuettelointinumero($tutkimus_id) {       
        // Ensin selvitetään miten moneen osaan luettelointinumero on jaettu, jotta tiedetään mikä osio on juokseva numero
        $splitQuery = DB::select("select 
                                        (CHAR_LENGTH(luettelointinumero) - CHAR_LENGTH(REPLACE(luettelointinumero, ':', ''))) / CHAR_LENGTH(':') as coloncount
                                        from
                                        ark_kuva k
                                        where
                                        k.ark_tutkimus_id = :tId
                                        and k.poistettu is null
                                        and k.otsikko is null
                                        and k.luettelointinumero is not null
                                        order by id desc
                                        limit 1;", array('tId' => $tutkimus_id));

        // Defaultataan alkuperäisen speksin lukuun 3, jos muuta ei tule. Position on siis
        // :-merkistä splitatun osion kohta joka otetaan käyttöön, alkaen ykkösestä.
        $position = 3;
        if(sizeof($splitQuery) > 0) {
            $position = $splitQuery[0]->coloncount;
            $position = intval($position)+1;
        }
        
        $q = DB::select("select k.luettelointinumero,
                                split_part(k.luettelointinumero, ':',:pos)::int as juokseva
                                from ark_kuva k
                                where k.ark_tutkimus_id = :tId
                                and k.poistettu is null
                                and k.otsikko is null
                                and k.luettelointinumero is not null
                                order by juokseva desc
                                limit 1;", array('tId' => $tutkimus_id, 'pos' => $position));

        if(sizeof($q) > 0) {
            return $q[0]->luettelointinumero;
        } else {
            return 0;
        }
    }

    public function files() {
        return $this->belongsToMany('App\Ark\ArkTiedosto', 'ark_tiedosto_tutkimus', 'ark_tutkimus_id');
    }

    // Jos käyttäjän rooli on katselija (=inventoija) haetaan pelkästään tutkimukset joissa hän on käyttäjänä
    // Muille haetaan kaikki aktiiviset tutkimukset.
    public static function getAktiivisetInventointitutkimukset($user_id) {
        $kayttaja = Kayttaja::where('id', '=', $user_id)->first();
        $tutkimukset = null;
        if($kayttaja->ark_rooli == 'katselija') {
            $tutkimukset = self::select('ark_tutkimus.*')
            ->withTutkija($user_id)
            ->withTutkimuslajit(5)
            ->where('ark_tutkimus.valmis', '=', 0)->get();
        } else {
            $tutkimukset = self::select('ark_tutkimus.*')
            ->withTutkimuslajit(5)
            ->where('ark_tutkimus.valmis', '=', 0)->get();
        }
        // Filtteröidään tutkimukset, joiden tutkimusaika ei ole tällä hetkellä
        $aktiivisetTutkimukset = array();
        $currentDate = date('Y-m-d');
        foreach($tutkimukset as $tutkimus) {
            if($tutkimus->valmis == false && $tutkimus->alkupvm <= $currentDate && ($tutkimus->loppupvm >= $currentDate || $tutkimus->loppupvm == null)) {
                array_push($aktiivisetTutkimukset, $tutkimus);
            }
        }
        return $aktiivisetTutkimukset;
    }
}
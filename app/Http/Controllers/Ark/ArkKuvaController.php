<?php

namespace App\Http\Controllers\Ark;

use App\Ark\ArkKuntoraportti;
use App\Http\Controllers\Controller;
use App\Kayttaja;
use App\Ark\ArkKuva;
use App\Ark\ArkKuvaAsiasana;
use App\Ark\Kohde;
use App\Ark\Loyto;
use App\Ark\Nayte;
use App\Ark\TutkimusalueYksikko;
use App\Ark\Tutkimus;
use App\Ark\Tutkimusalue;
use App\Library\String\MipJson;
use App\Utils;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Exception;
use Intervention\Image\Facades\Image;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Illuminate\Support\Facades\Validator;
use App\Ark\ArkKuvaLoyto;
use App\Ark\ArkKuvaNayte;
use App\Ark\ArkKuvaYksikko;
use App\Ark\ArkKuvaKohde;
use App\Ark\ArkKuvaKuntoraportti;
use App\Ark\ArkKuvaTutkimus;
use App\Ark\ArkKuvaTutkimusalue;
use Illuminate\Database\QueryException;
use App\Ark\Rontgenkuva;
use App\Ark\ArkKuvaRontgenkuva;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;


class ArkKuvaController extends Controller {
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request) {

        /*
         * Role check
         */
        $hasPermission = false;
        if($request->input('ark_tutkimus_id')) {
            $hasPermission = Kayttaja::hasArkTutkimusSubPermission('arkeologia.ark_kuva.katselu', $request->input('ark_tutkimus_id'));
        }
        if($request->input('ark_kohde_id')) {
            $hasPermission = Kayttaja::hasPermission('arkeologia.ark_kohde.katselu');
        }
        //Jos tehdään hakuja, tarkastellaan oikeudet jokaiselle kuvalle erikseen myöhemmin.
        if($request->input('searchPage')) {
            $hasPermission = true;
        }

        if(!$hasPermission) {
            MipJson::setGeoJsonFeature();
            MipJson::setResponseStatus(Response::HTTP_FORBIDDEN);
            MipJson::addMessage(Lang::get('validation.custom.permission_denied'));
            return MipJson::getJson();
        }

        $validator = Validator::make($request->all(), [
            "ark_kohde_id"				    => "numeric|exists:ark_kohde,id",
            "ark_tutkimus_id"               => "numeric|exists:ark_tutkimus,id"
        ]);

        if ($validator->fails()) {
            MipJson::setGeoJsonFeature();
            MipJson::addMessage(Lang::get('validation.custom.user_input_validation_failed'));
            foreach($validator->errors()->all() as $error) {
                MipJson::addMessage($error);
                MipJson::setResponseStatus(Response::HTTP_BAD_REQUEST);
            }

            return MipJson::getJson();
        }

          try {
            $rivi = (isset($request->rivi) && is_numeric($request->rivi)) ? $request->rivi : 0;
            $riveja = (isset($request->rivit) && is_numeric($request->rivit)) ? $request->rivit : 100;
            $jarjestys_kentta = (isset($request->jarjestys)) ? $request->jarjestys : "ark_kuva.id";
            $jarjestys_suunta = (isset($request->jarjestys_suunta)) ? ($request->jarjestys_suunta == "laskeva" ? "desc" : "asc") : "asc";

            $entities = ArkKuva::getAll()->with(
                array('luoja',
                    'muokkaaja',
                    'asiasanat',
                    'konservointivaihe',
                    'kuvayksikot.yksikko',
                    'kuvaloydot.loyto',
                    'kuvanaytteet.nayte',
                    'kuvakohteet.kohde.kunnatkylat.kunta',
                    'kuvatutkimusalueet.tutkimusalue' => function($query) {
                        $query->select('id', 'nimi', 'ark_tutkimus_id');
                    },
                    'tutkimukset',
                    'kuvatyyppi'
                ))->orderBy($jarjestys_kentta, $jarjestys_suunta);

            if($request->input("ark_loyto_id") && $request->input("ark_loyto_id") !== 'null') {
                $entities->withLoytoId($request->input("ark_loyto_id"));
            }
            if($request->input("ark_nayte_id") && $request->input("ark_nayte_id") !== 'null') {
                $entities->withNayteId($request->input("ark_nayte_id"));
            }
            if($request->input("ark_yksikko_id") && $request->input("ark_yksikko_id") !== 'null') {
                $entities->withYksikkoId($request->input("ark_yksikko_id"));
            } else if($request->input("yksikkotunnus")) {
                $entities->withYksikkoTunnus($request->input("yksikkotunnus"));
            }
            if($request->input("ark_tutkimus_id") && ($request->input("ark_tutkimusalue_id") == 'null' || $request->input("ark_tutkimusalue_id") == null)) {
                $entities->withTutkimusId($request->input("ark_tutkimus_id"));
            } else if($request->input("ark_tutkimus_id") && $request->input("ark_tutkimusalue_id") != 'null') {
                $entities->withTutkimusalueId($request->input("ark_tutkimusalue_id"));
            }
            // Tutkimuksen näkymään haettavat kuvat - ei näytetä mm. rontgen ja kuntoraporttien kuvia.
            if($request->input("ark_tutkimus_id") && $request->input("tutkimus_view")) {
                $entities->withTutkimusId($request->input("ark_tutkimus_id"), true);
            }
            if($request->input("ark_kohde_id")) {
                $entities->withKohdeId($request->input("ark_kohde_id"));
            }
            if($request->input("muinaisjaannostunnus")) {
                $entities->withKohdeMjTunnus($request->input("muinaisjaannostunnus"));
            }
            if($request->input("kohdelajit")) {
                $entities->withKohdeLajit($request->input("kohdelajit"));
            }
            if($request->input("tutkimus_lyhenne")) {
                $entities->withTutkimusLyhenne($request->input("tutkimus_lyhenne"));
            }
            if($request->input("asiasanat")) {
                $entities->withAsiasanat($request->input("asiasanat"));
            }
            if($request->input("luettelointinumero")) {
                $entities->withLuettelointinumero($request->input("luettelointinumero"));
            }
            if($request->input("otsikko")) {
                $entities->withOtsikko($request->input("otsikko"));
            }
            if($request->input("kuvaus")) {
                $entities->withKuvaus($request->input("kuvaus"));
            }
            if($request->input("lisatiedot")) {
                $entities->withLisatiedot($request->input("lisatiedot"));
            }
            if($request->input("kuvaaja")) {
                $entities->withKuvaaja($request->input("kuvaaja"));
            }
            if($request->input("ark_rontgenkuva_id") && $request->input("ark_rontgenkuva_id") !== 'null') {
                $entities->withRontgenKuva($request->input("ark_rontgenkuva_id"));
            }
            if($request->input("ark_kuntoraportti_id") && $request->input("ark_kuntoraportti_id") !== 'null') {
                $entities->withKuntoraportti($request->input("ark_kuntoraportti_id"));
            }

            $total_rows = Utils::getCount($entities);
            $entities->withLimit($rivi, $riveja);
            $entities = $entities->get();

            if(count($entities) <= 0) {
                MipJson::initGeoJsonFeatureCollection(count($entities), $total_rows);
                MipJson::addMessage(Lang::get('kuva.search_not_found'));
                return MipJson::getJson();
            }

            $this->asetaTunnistekuvaKentta($entities, $request);

            if($request->input("searchPage") != 'true') {
                // Luetteloitujen ja luetteloimattomien suodatus
                if($request->input("luetteloitu") == 'true'){
                    $luetteloitu = true;
                }else{
                    $luetteloitu = false;
                }

                $this->suodataLuetteloidut($entities, $luetteloitu, $request);
            }

            $returnEntities = [];

            foreach($entities as $entity) {
                //Tarkastetaan oikeudet - ark_tutkimus_id löytyy kaikilta tutkimuksiin liittyviltä kuvilta
                if($entity->ark_tutkimus_id) {
                    $entity->oikeudet = Kayttaja::getArkTutkimusSubPermissions($entity->ark_tutkimus_id);
                } else {
                    //Kohteeseen liitetty kuva - ei ark_tutkimus_idtä
                    //Kohteisiin liitetyt oikeudet tulevat suoraan kannasta.
                    $entity->oikeudet = Kayttaja::getPermissionsByEntityOnly('ark_kohde');
                }
                //Ei palauteta kuvia joihin ei ole oikeutta
                if($entity->oikeudet && $entity->oikeudet['katselu'] == true) {
                    if(!$request->input("kuvatyyppi")) {
                    array_push($returnEntities, $entity);
                }
                    else{ //Palautetaan kuvat näkymän perusteella löytö/konservointi, paitsi tunnistekuva näytetään aina löydön kuvissa (tyyppi 1)
                        $loydonkuva = (($entity->kuvatyyppi && $entity->kuvatyyppi->kuva_tyyppi == $request->input("kuvatyyppi")) || ($entity->tunnistekuva == true && $request->input("kuvatyyppi") == 1));
                        if ($loydonkuva){
                            array_push($returnEntities, $entity);
                        }
                    }
                }
            }

            MipJson::initGeoJsonFeatureCollection(count($returnEntities), $total_rows);
            //Hoidetaan palautettaville kuville urlit ja relaatiot mukaan
            foreach ($returnEntities as $entity) {
                $images = ArkKuva::getImageUrls($entity->polku.$entity->tiedostonimi);
                $entity->url = $images->original;
                $entity->url_tiny = $images->tiny;
                $entity->url_small = $images->small;
                $entity->url_medium = $images->medium;
                $entity->url_large = $images->large;

                $this->muodostaLinkit($entity);

                // Deserialisoidaan JSON string kannasta
                $entity->migraatiodata = json_decode($entity->migraatiodata, true);

                MipJson::addGeoJsonFeatureCollectionFeaturePoint(null, $entity);
            }
            MipJson::addMessage(Lang::get('kuva.found_count',["count" => count($returnEntities)]));

        } catch(Exception $e) {
            Log::debug($e);
            MipJson::setGeoJsonFeature();
            MipJson::setResponseStatus(Response::HTTP_INTERNAL_SERVER_ERROR);
            MipJson::addMessage(Lang::get('kuva.search_failed'));
        }
        return MipJson::getJson();
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request) {

        /*
         * Role check
         */
        if(!Kayttaja::hasArkTutkimusSubPermission('arkeologia.ark_kuva.luonti', $request->input('ark_tutkimus_id'))) {
            MipJson::setGeoJsonFeature();
            MipJson::setResponseStatus(Response::HTTP_FORBIDDEN);
            MipJson::addMessage(Lang::get('validation.custom.permission_denied'));
            return MipJson::getJson();
        }

        $maxImageSize = config('app.max_image_size');

        //Tiedosto validation removed as frontend doesn't post 'tiedosto' anymore
        $validator = Validator::make($request->all(), [
            "tiedosto"			=> "required|max:" . $maxImageSize . "|mimes:jpg,jpeg,gif,tif,tiff,png",
            "entiteetti_tyyppi" => "required|numeric", //|exists:entiteetti_tyyppi,id
            "entiteetti_id"		=> "required|numeric"
        ]);

        if ($validator->fails()) {
            MipJson::setGeoJsonFeature();
            MipJson::addMessage(Lang::get('validation.custom.user_input_validation_failed'));
            foreach($validator->errors()->all() as $error) {
                MipJson::addMessage($error);
                MipJson::setResponseStatus(Response::HTTP_BAD_REQUEST);
            }
            return MipJson::getJson();
        }

        //Käyttäjän antama luettelointinumero, tarkastetaan ennen tiedoston tallennusta
        $annettuLuettelointinumero = trim((string) $request->input('luettelointinumero'));
        if($annettuLuettelointinumero == "null") {
            $annettuLuettelointinumero = "";
        }
        if($request->luetteloi == "true" && $annettuLuettelointinumero !== "") {
            if(!ArkKuva::isLuettelointinumeroUnique($annettuLuettelointinumero)) {
                MipJson::setGeoJsonFeature();
                MipJson::addMessage("Luettelointinumero ei ole uniikki");
                MipJson::setResponseStatus(Response::HTTP_BAD_REQUEST);
                return MipJson::getJson();
            }
        }

        // wrap the operations into a transaction
        DB::beginTransaction();
        Utils::setDBUser();
        try {
            $file 				= $request->file('tiedosto');
            $file_extension 	= $file->getClientOriginalExtension();
            $file_originalname 	= $file->getClientOriginalName();
            $file_name			= Str::random(32); //.".".$file_extension;//$request->luettelointinumero;
            $file_basepath		= storage_path()."/".config('app.image_upload_path');
            $file_subpath		= Carbon::now()->format("Y/m/");
            $file_path			= $file_basepath.$file_subpath;
            $file_fullname		= $file_path.$file_name.".".$file_extension;
            $user_id			= JWTAuth::toUser(JWTAuth::getToken())->id;

            /*
             * Create the directory if it does not exist
             */
            if(!File::exists($file_path)) {
                File::makeDirectory($file_path, 0775, true);
            }

            //Make sure the name is unique
            while ( File::exists ( $file_path . "/" . $file_name . "." . "$file_extension" ) ) {
                $file_name = Str::random ( 32 );
            }

            /*
             * Move the uploaded file to its final destination
             */
            $file->move($file_path, $file_name.".".$file_extension);

            /*
             * Create the file and store it into DB and filesystem
             */
            $entity = new ArkKuva($request->all());

            //PHP / Laravel castaa sisään tulevan null arvon "null" arvoksi
            //Korjataan tämä
            if($entity->ark_tutkimus_id == "null") {
                $entity->ark_tutkimus_id = null;
            }
            $entity->tiedostonimi = $file_name.".".$file_extension;
            $entity->alkup_tiedostonimi = $file_originalname;
            $entity->polku = $file_subpath;
            $entity->julkinen = false;
            $author_field = ArkKuva::CREATED_BY;
            $entity->$author_field = Auth::user()->id;

            //Luodaan luettelointinumero jos luetteloi on true, ellei käyttäjä antanut omaa
            if($request->luetteloi == "true") {
                if($annettuLuettelointinumero !== "") {
                    $entity->luettelointinumero = $annettuLuettelointinumero;
                } else {
                    $entity->luettelointinumero = $this->seuraavaLuettelointinumeroFor($request->entiteetti_tyyppi, $request->input('entiteetti_id'), $entity->ark_tutkimus_id);
                }
            }

            $entity->save();

            /*
             * Create thumbnails
             */
            $this->createThumbnails($file_path, $file_name, $file_fullname);

            //Linkataan itemiin josta kuva lisättiin
            $this->linkToItem($entity, $request);

            $this->paivitaTunnistekuva($entity->id, $request);

            MipJson::setGeoJsonFeature();
            MipJson::addMessage(Lang::get('kuva.save_success'));
            MipJson::setGeoJsonFeature(null, array("id" => $entity->id));

            // And commit the transaction as all went well
            DB::commit();

        } catch(Exception $e) {
            DB::rollback();
            Log::debug($e);

            MipJson::setGeoJsonFeature();
            MipJson::setResponseStatus(Response::HTTP_INTERNAL_SERVER_ERROR);
            MipJson::addMessage(Lang::get('kuva.save_failed'));
        }
        return MipJson::getJson();
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show(Request $request, $id) {

        /*
         * Role check
         */
        if(!Kayttaja::hasPermissionForEntity('arkeologia.ark_kuva.katselu', $id)) {
            MipJson::setGeoJsonFeature();
            MipJson::setResponseStatus(Response::HTTP_FORBIDDEN);
            MipJson::addMessage(Lang::get('validation.custom.permission_denied'));
            return MipJson::getJson();
        }

        if(!is_numeric($id)) {
            MipJson::addMessage(Lang::get('validation.custom.user_input_validation_failed'));
            MipJson::setResponseStatus(Response::HTTP_BAD_REQUEST);
            return MipJson::getJson();
        }
        try {
            $entity = ArkKuva::getSingle($id)->with(
                array('luoja',
                    'muokkaaja',
                    'asiasanat',
                    'kuvayksikot.yksikko',
                    'kuvaloydot.loyto',
                    'kuvanaytteet.nayte',
                    'kuvakohteet.kohde.kunnatkylat.kunta',
                    'tutkimukset',
                    'kuvatutkimusalueet.tutkimusalue' => function($query) {
                        $query->select('id', 'nimi', 'ark_tutkimus_id');
                    }
                ))->first();
            if(!$entity) {
                MipJson::setGeoJsonFeature();
                MipJson::setResponseStatus(Response::HTTP_NOT_FOUND);
                MipJson::addMessage(Lang::get('kuva.search_not_found'));

                return MipJson::getJson();
            }

            $images = ArkKuva::getImageUrls($entity->polku.$entity->tiedostonimi);

            $entity->url = $images->original;
            $entity->url_tiny = $images->tiny;
            $entity->url_small = $images->small;
            $entity->url_medium = $images->medium;
            $entity->url_large = $images->large;

            $this->muodostaLinkit($entity);

            // Ikkunan entiteetin mukaan, kuten kuvalistassa. Ilman entiteettiä vanha ark_kuva.tunnistekuva.
            $ikkuna = $this->ikkunanEntiteetti($request);
            if($ikkuna) {
                $entity->tunnistekuva = ArkKuva::tunnistekuvaId($ikkuna[0], $ikkuna[1]) == $entity->id;
            }

            MipJson::setGeoJsonFeature(null, $entity);
            MipJson::addMessage(Lang::get('kuva.search_success'));
        }
        catch(QueryException $e) {
            Log::debug($e);
            MipJson::addMessage(Lang::get('kuva.search_failed'));
            MipJson::setResponseStatus(Response::HTTP_INTERNAL_SERVER_ERROR);
        }
        return MipJson::getJson();
    }


    public function viewSmall($id) {
        if(!is_numeric($id)) {
            MipJson::setResponseStatus(Response::HTTP_BAD_REQUEST);
            return;
        }

        try {

            $entity = ArkKuva::getSingle($id)->with('luoja')->first();
            if(!$entity) {
                MipJson::setResponseStatus(Response::HTTP_NOT_FOUND);
                return;
            }

            $images = ArkKuva::getImageUrls($entity->polku.$entity->tiedostonimi);
            $url = $images->medium;

            if ($url) {
                return redirect( $url );
            } else {
                MipJson::setResponseStatus(Response::HTTP_NOT_FOUND);
                return;
            }
        } catch(QueryException $e) {
            MipJson::setResponseStatus(Response::HTTP_INTERNAL_SERVER_ERROR);
            return;
        }
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id) {
        /*
         * Role check
         * The user has permission to delete images he/she has uploaded even if the user has role inventojia, tutkija or ulkopuolinen tutkija
         */
        if(!Kayttaja::hasPermissionForEntity('arkeologia.ark_kuva.muokkaus', $id)) {
            MipJson::setGeoJsonFeature();
            MipJson::setResponseStatus(Response::HTTP_FORBIDDEN);
            MipJson::addMessage(Lang::get('validation.custom.permission_denied'));
            return MipJson::getJson();
        }

        $validator = Validator::make($request->all(), [
            'kuvaus'			=> 'nullable|string',
            'kuvaaja'			=> 'nullable|string',
            "julkinen"			=> "nullable|boolean"
        ]);

        if ($validator->fails()) {
            MipJson::setGeoJsonFeature();
            MipJson::addMessage(Lang::get('validation.custom.user_input_validation_failed'));
            foreach($validator->errors()->all() as $error) {
                MipJson::addMessage($error);
                MipJson::setResponseStatus(Response::HTTP_BAD_REQUEST);
            }
            return MipJson::getJson();
        }

        // wrap the operations into a transaction
        DB::beginTransaction();
        Utils::setDBUser();

        try {
            $entity = ArkKuva::find($id);

            //Onko kuva luetteloitu aikaisemmin
            $luetteloitu = strlen($entity->luettelointinumero) > 0 ? true : false;

            if(!$entity){
                DB::rollback();
                MipJson::setGeoJsonFeature();
                MipJson::addMessage(Lang::get('kuva.search_not_found'));
                MipJson::setResponseStatus(Response::HTTP_NOT_FOUND);
                return MipJson::getJson();
            }
            $entity->fill($request->all());

            //Jos kuvalla on ollut luettelointinumero, tarkasta sen uniikkius ja tallenna
            if($luetteloitu) {
                if(!$request->luettelointinumero) {
                    DB::rollback();
                    //Virhe, luettelointinumero pitää olla!
                    MipJson::setGeoJsonFeature();
                    MipJson::addMessage("Luettelointinumero puuttuu");
                    MipJson::setResponseStatus(Response::HTTP_BAD_REQUEST);
                    return MipJson::getJson();
                }
                $isUnique = ArkKuva::isLuettelointinumeroUnique($request->luettelointinumero, $entity->id);
                if($isUnique) {
                    $entity->luettelointinumero = $request->luettelointinumero;
                } else {
                    DB::rollback();
                    //Virhe, luettelointinumero pitää olla!
                    MipJson::setGeoJsonFeature();
                    MipJson::addMessage("Luettelointinumero ei ole uniikki");
                    MipJson::setResponseStatus(Response::HTTP_BAD_REQUEST);
                    return MipJson::getJson();
                }
            }

            $author_field = ArkKuva::UPDATED_BY;
            $when_field = ArkKuva::UPDATED_AT;
            $entity->$author_field = Auth::user()->id;
            $entity->$when_field = Carbon::now();

            $entity->save();

            //Tallennetaan asiasanat
            ArkKuvaAsiasana::paivita_asiasanat($entity->id, $request->asiasanat);

            //Linkitetään muihin
            //Tallennetaan linkattavat löydöt ja yksikot
            ArkKuva::linkita_loydot($entity->id, $request->loydot, $request->kuvaTyyppi);
            ArkKuva::linkita_naytteet($entity->id, $request->naytteet);
            ArkKuva::linkita_yksikot($entity->id, $request->yksikot);
            ArkKuva::linkita_kohteet($entity->id, $request->kohteet);
            ArkKuva::linkita_tutkimusalueet($entity->id, $request->tutkimusalueet);

            $this->paivitaTunnistekuva($entity->id, $request);

            MipJson::setGeoJsonFeature();
            MipJson::addMessage(Lang::get('kuva.save_success'));
            MipJson::setGeoJsonFeature(null, array("id" => $entity->id, "loydot" => $request->loydot, "naytteet" => $request->naytteet, "yksikot" => $request->yksikot));

            DB::commit();

        } catch(Exception $e) {
            Log::debug($e);
            DB::rollback();
            MipJson::setGeoJsonFeature();
            MipJson::setResponseStatus(Response::HTTP_INTERNAL_SERVER_ERROR);
            MipJson::addMessage(Lang::get('kuva.save_failed'));
        }
        return MipJson::getJson();
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy(Request $request, $id) {

        /*
         * Role check
         */
        if(!Kayttaja::hasPermissionForEntity('arkeologia.ark_kuva.poisto', $id)) {
            MipJson::setGeoJsonFeature();
            MipJson::setResponseStatus(Response::HTTP_FORBIDDEN);
            MipJson::addMessage(Lang::get('validation.custom.permission_denied'));
            return MipJson::getJson();
        }

        $entity = ArkKuva::find($id);

        if(!$entity) {
            MipJson::setGeoJsonFeature();
            MipJson::addMessage(Lang::get('kuva.search_not_found'));
            MipJson::setResponseStatus(Response::HTTP_NOT_FOUND);
            return MipJson::getJson();
        }

        /*
         * delete file(s) from filesystem
         * --> do not delete files, just mark the file as "deleted" in db
         *
         $file_path		= storage_path()."/".getenv('IMAGE_UPLOAD_PATH').$entity->polku.explode(".", $entity->nimi)[0];
         $file_extension = explode(".", $entity->nimi)[1];
         if(File::exists($file_path.".".$file_extension))
         File::delete($file_path.".".$file_extension);
         if(File::exists($file_path."_LARGE.".$file_extension))
         File::delete($file_path."_LARGE.".$file_extension);
         if(File::exists($file_path."_MEDIUM.".$file_extension))
         File::delete($file_path."_MEDIUM.".$file_extension);
         if(File::exists($file_path."_SMALL.".$file_extension))
         File::delete($file_path."_SMALL.".$file_extension);
         if(File::exists($file_path."_TINY.".$file_extension))
         File::delete($file_path."_TINY.".$file_extension);
         */

         try {

             DB::beginTransaction();
             Utils::setDBUser();

             $author_field = ArkKuva::DELETED_BY;
             $when_field = ArkKuva::DELETED_AT;
             $entity->$author_field = Auth::user()->id;
             $entity->$when_field = \Carbon\Carbon::now();
             $entity->save();

             //Poistetaan linkitykset
             ArkKuva::linkita_loydot($entity->id, []);
             ArkKuva::linkita_naytteet($entity->id, []);
             ArkKuva::linkita_yksikot($entity->id, []);
             ArkKuva::linkita_kohteet($entity->id, []);
             ArkKuva::linkita_tutkimusalueet($entity->id, []);

             ArkKuva::poistaTunnistekuvaOsoittimet($entity->id);

             // Poistetaan mahdollinen kohde, tutkimus tai tutkimusalue kuva.
             // Poisto tehdään näin koska yhdistelmä PK tyylin modelissa ei tunnu laravel toimivan, kuten normi Id PK mallissa.
             switch ($request->input('entiteetti_tyyppi')) {
                 case 14: // Tutkimus
                     // Haetaan mahdollinen tutkimuksen kuva
                     $tutkimusKuva = ArkKuvaTutkimus::where('ark_kuva_id', '=', $id)->first();
                     if($tutkimusKuva){
                         DB::table('ark_kuva_tutkimus')->where('ark_kuva_id', '=', $id)->delete();
                     }

                     break;
                 case 15: //Kohde
                     // Haetaan mahdollinen kohteen kuva
                     $kohdeKuva = ArkKuvaKohde::where('ark_kuva_id', '=', $id)->first();
                     if($kohdeKuva){
                         DB::table('ark_kuva_kohde')->where('ark_kuva_id', '=', $id)->delete();
                     }

                     break;
                 case 16: // Tutkimusalue
                     // Haetaan mahdollinen tutkimusalueen kuva
                     $tutkimusalueKuva = ArkKuvaTutkimusalue::where('ark_kuva_id', '=', $id)->first();
                     if($tutkimusalueKuva){
                         DB::table('ark_kuva_tutkimusalue')->where('ark_kuva_id', '=', $id)->delete();
                     }

                     break;
             }

             DB::commit();

             MipJson::addMessage(Lang::get('kuva.delete_success'));
             MipJson::setGeoJsonFeature(null, array("id" => $entity->id));

         } catch(Exception $e) {
             DB::rollback();

             MipJson::setGeoJsonFeature();
             MipJson::addMessage(Lang::get('kuva.delete_failed'));
             MipJson::setResponseStatus(Response::HTTP_INTERNAL_SERVER_ERROR);
         }

         return MipJson::getJson();
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function isLuettelointinumeroUnique(Request $request) {
        try {
            $isUnique = ArkKuva::isLuettelointinumeroUnique($request->luettelointinumero, $request->kuvaId);
            MipJson::setGeoJsonFeature(null, $isUnique);
        }
        catch(Exception $e) {
            MipJson::addMessage("Luettelointinumeron tarkastus epäonnistui");
            MipJson::setResponseStatus(Response::HTTP_INTERNAL_SERVER_ERROR);
        }
        return MipJson::getJson();
    }

    /*
     * Palauttaa luettelointinumeron, jonka POST antaisi nyt. Ei tallenna mitään.
     */
    public function seuraavaLuettelointinumero(Request $request) {

        /*
         * Role check - sama kuin POST
         */
        if(!Kayttaja::hasArkTutkimusSubPermission('arkeologia.ark_kuva.luonti', $request->input('ark_tutkimus_id'))) {
            MipJson::setGeoJsonFeature();
            MipJson::setResponseStatus(Response::HTTP_FORBIDDEN);
            MipJson::addMessage(Lang::get('validation.custom.permission_denied'));
            return MipJson::getJson();
        }

        $input = $request->all();
        if(isset($input['ark_tutkimus_id']) && $input['ark_tutkimus_id'] == "null") {
            $input['ark_tutkimus_id'] = null;
        }

        $validator = Validator::make($input, [
            "entiteetti_tyyppi" => "required|numeric|in:13,14,15,16,17,18,19,22",
            "entiteetti_id"     => "required|numeric",
            "ark_tutkimus_id"   => "nullable|numeric|exists:ark_tutkimus,id"
        ]);

        if ($validator->fails()) {
            MipJson::setGeoJsonFeature();
            MipJson::addMessage(Lang::get('validation.custom.user_input_validation_failed'));
            foreach($validator->errors()->all() as $error) {
                MipJson::addMessage($error);
                MipJson::setResponseStatus(Response::HTTP_BAD_REQUEST);
            }
            return MipJson::getJson();
        }

        try {
            $arkTutkimusId = $input['ark_tutkimus_id'] ?? null;
            $ln = $this->seuraavaLuettelointinumeroFor($input['entiteetti_tyyppi'], $input['entiteetti_id'], $arkTutkimusId, true);

            MipJson::setGeoJsonFeature(null, ['luettelointinumero' => $ln]);
        }
        catch(BadRequestHttpException $e) {
            MipJson::setGeoJsonFeature();
            MipJson::addMessage($e->getMessage());
            MipJson::setResponseStatus(Response::HTTP_BAD_REQUEST);
        }
        catch(Exception $e) {
            Log::debug($e);
            MipJson::addMessage("Luettelointinumeron haku epäonnistui");
            MipJson::setResponseStatus(Response::HTTP_INTERNAL_SERVER_ERROR);
        }
        return MipJson::getJson();
    }

    /*
     * Esimerkiksi jos päänumero on 2015:25 -> luettelointinumero on DT2015:25:1
     * Palauttaa null, jos numeroa ei anneta. Käytössä POST ja seuraavaluettelointinumero.
     * $tiukka: puuttuva kohde -> BadRequestHttpException (seuraavaluettelointinumero). POST:n käytös ennallaan.
     */
    private function seuraavaLuettelointinumeroFor($entiteettiTyyppi, $entiteettiId, $arkTutkimusId, $tiukka = false) {

        if($tiukka) {
            $this->tarkistaNumeroinninKohde($entiteettiTyyppi, $entiteettiId, $arkTutkimusId);
        }

        $ln = "DT";
        if($entiteettiTyyppi == 17) {
            //Löytö - varmistetaan tutkimuksen löytyminen myös irtolöytö tyypeillä
            if($arkTutkimusId){

                //Päänumero tutkimukselta
                $tutkimus = Tutkimus::getSingle($arkTutkimusId)->first();
                $ln .= $tutkimus->digikuva_paanumero;
                $viimeisinLuettelointinumero = Tutkimus::getViimeisinLuettelointinumero($arkTutkimusId);
            }else{
                $l = Loyto::getSingle($entiteettiId)->with('yksikko.tutkimusalue.tutkimus')->first();
                //Päänumero tutkimukselta
                $ln .= $l->yksikko->tutkimusalue->tutkimus->digikuva_paanumero;
                $viimeisinLuettelointinumero = Tutkimus::getViimeisinLuettelointinumero($l->yksikko->tutkimusalue->tutkimus->id);
            }

            if($viimeisinLuettelointinumero) {
                //Otetaan luettelointinumeron viimeinen osio viimeisimmän : merkin jälkeen:
                $startIndex = strrpos($viimeisinLuettelointinumero, ':');
                $viimeisinJuoksevaNumero = substr($viimeisinLuettelointinumero, $startIndex+1);
                $next = intval($viimeisinJuoksevaNumero)+1;
                $ln .= ":" . $next;

                return $ln;

            }else{
                // ensimmäinen lisäys
                $ln .= ":" . 1;
                return $ln;
            }
        } else if($entiteettiTyyppi == 18){
            // Näyte
            if($arkTutkimusId){
                //Päänumero tutkimukselta
                $tutkimus = Tutkimus::getSingle($arkTutkimusId)->first();
                $ln .= $tutkimus->digikuva_paanumero;

                $nayte = Nayte::getSingle($entiteettiId);

                $viimeisinLuettelointinumero = Tutkimus::getViimeisinLuettelointinumero($arkTutkimusId);
                //Otetaan luettelointinumeron viimeinen osio viimeisimmän : merkin jälkeen:
                $startIndex = strrpos($viimeisinLuettelointinumero, ':');
                $viimeisinJuoksevaNumero = substr($viimeisinLuettelointinumero, $startIndex+1);
                $next = intval($viimeisinJuoksevaNumero)+1;
                $ln .= ":" . $next;

                return $ln;

            }
        } else if($entiteettiTyyppi == 13) {
            //Yksikko - haetaan tutkimukselta päänumero
            $y = TutkimusalueYksikko::getSingle($entiteettiId)->with('tutkimusalue.tutkimus')->first();
            if($y) {
                //Päänumero tutkimukselta
                $ln .= $y->tutkimusalue->tutkimus->digikuva_paanumero;

                $viimeisinLuettelointinumero = Tutkimus::getViimeisinLuettelointinumero($y->tutkimusalue->tutkimus->id);
                //Otetaan luettelointinumeron viimeinen osio viimeisimmän : merkin jälkeen:
                $startIndex = strrpos($viimeisinLuettelointinumero, ':');
                $viimeisinJuoksevaNumero = substr($viimeisinLuettelointinumero, $startIndex+1);
                $next = intval($viimeisinJuoksevaNumero)+1;
                $ln .= ":" . $next;

                return $ln;
            }
        } else if($entiteettiTyyppi == 14) {
            //Tutkimus - haetaan tutkimukselta päänumero
            $t = Tutkimus::getSingle($entiteettiId)->first();

            if($t) {
                //Päänumero tutkimukselta
                $ln .= $t->digikuva_paanumero;

                $viimeisinLuettelointinumero = Tutkimus::getViimeisinLuettelointinumero($t->id);

                //Otetaan luettelointinumeron viimeinen osio viimeisimmän : merkin jälkeen:
                $startIndex = strrpos($viimeisinLuettelointinumero, ':');
                $viimeisinJuoksevaNumero = substr($viimeisinLuettelointinumero, $startIndex+1);
                $next = intval($viimeisinJuoksevaNumero)+1;
                $ln .= ":" . $next;

                return $ln;
            }
        } else if($entiteettiTyyppi == 16) {
            //Tutkimusalue - haetaan tutkimukselta päänumero
            $tk = Tutkimus::getSingle($arkTutkimusId)->first();

            if($tk) {
                //Päänumero tutkimukselta
                $ln .= $tk->digikuva_paanumero;

                $viimeisinLuettelointinumero = Tutkimus::getViimeisinLuettelointinumero($tk->id);
                //Otetaan luettelointinumeron viimeinen osio viimeisimmän : merkin jälkeen:
                $startIndex = strrpos($viimeisinLuettelointinumero, ':');
                $viimeisinJuoksevaNumero = substr($viimeisinLuettelointinumero, $startIndex+1);
                $next = intval($viimeisinJuoksevaNumero)+1;
                $ln .= ":" . $next;

                return $ln;
            }
        }
        return null;
    }

    /*
     * Varmistaa, että seuraavaLuettelointinumeroFor löytää kohteen ja tutkimuksen, jolta päänumero haetaan.
     * Tyypit ilman numerointia (kohde, röntgen, kuntoraportti) ohitetaan.
     */
    private function tarkistaNumeroinninKohde($entiteettiTyyppi, $entiteettiId, $arkTutkimusId) {
        $mallit = [13 => TutkimusalueYksikko::class, 14 => Tutkimus::class, 16 => Tutkimusalue::class, 17 => Loyto::class, 18 => Nayte::class];
        if(!isset($mallit[$entiteettiTyyppi])) {
            return;
        }

        $kysely = $mallit[$entiteettiTyyppi]::getSingle($entiteettiId);
        if($entiteettiTyyppi == 13) {
            $kysely->with('tutkimusalue.tutkimus');
        } else if($entiteettiTyyppi == 17) {
            $kysely->with('yksikko.tutkimusalue.tutkimus');
        }
        $kohde = $kysely->first();
        if(!$kohde) {
            throw new BadRequestHttpException("Kohdetta ei löydy");
        }

        // Tutkimus samalla tavalla kuin seuraavaLuettelointinumeroFor sen hakee
        if($entiteettiTyyppi == 13) {
            $tutkimus = optional($kohde->tutkimusalue)->tutkimus;
        } else if($entiteettiTyyppi == 14) {
            $tutkimus = $kohde;
        } else if($entiteettiTyyppi == 17 && !$arkTutkimusId) {
            $tutkimus = optional(optional($kohde->yksikko)->tutkimusalue)->tutkimus;
        } else if(!$arkTutkimusId) {
            // Näyte ja tutkimusalue ilman tutkimusta: POST tallentaa ilman numeroa -> null
            return;
        } else {
            $tutkimus = Tutkimus::getSingle($arkTutkimusId)->first();
        }
        if(!$tutkimus) {
            throw new BadRequestHttpException("Tutkimusta ei löydy");
        }
    }

    private function linkToItem($entity, $request) {
        //Linkataan oletuksena itemiin josta kuva lisättiin
        switch ($request->get('entiteetti_tyyppi')) {
            case 17:
                $maxJarjestys = DB::table('ark_kuva_loyto')->where('ark_loyto_id', '=', $request->get('entiteetti_id'))->max('jarjestys')+1;
                $loyto = Loyto::find($request->get('entiteetti_id'));
                $kuvaLoyto = new ArkKuvaLoyto();
                $kuvaLoyto->luoja = Auth::user()->id;
                $kuvaLoyto->ark_kuva_id = $entity->id;
                $kuvaLoyto->ark_loyto_id = $loyto->id;
                $kuvaLoyto->jarjestys = $maxJarjestys;
                $kuvaLoyto->kuva_tyyppi = $request->get('kuva_tyyppi');
                $kuvaLoyto->save();
                break;
            case 18:
                $maxJarjestys = DB::table('ark_kuva_nayte')->where('ark_nayte_id', '=', $request->get('entiteetti_id'))->max('jarjestys')+1;
                $nayte = Nayte::find($request->get('entiteetti_id'));
                $kuvaNayte = new ArkKuvaNayte();
                $kuvaNayte->luoja = Auth::user()->id;
                $kuvaNayte->ark_kuva_id = $entity->id;
                $kuvaNayte->ark_nayte_id = $nayte->id;
                $kuvaNayte->jarjestys = $maxJarjestys;
                $kuvaNayte->save();
                break;
            case 13:
                $maxJarjestys = DB::table('ark_kuva_yksikko')->where('ark_yksikko_id', '=', $request->get('entiteetti_id'))->max('jarjestys')+1;
                $yksikko = TutkimusalueYksikko::find($request->get('entiteetti_id'));
                $kuvaYksikko = new ArkKuvaYksikko();
                $kuvaYksikko->luoja = Auth::user()->id;
                $kuvaYksikko->ark_kuva_id = $entity->id;
                $kuvaYksikko->ark_yksikko_id = $yksikko->id;
                $kuvaYksikko->jarjestys = $maxJarjestys;
                $kuvaYksikko->save();
                break;
            case 14: // Tutkimus
                $maxJarjestys = DB::table('ark_kuva_tutkimus')->where('ark_tutkimus_id', '=', $request->get('entiteetti_id'))->max('jarjestys')+1;
                $tutkimus = Tutkimus::find($request->get('entiteetti_id'));
                $kuvaTutkimus = new ArkKuvaTutkimus();
                $kuvaTutkimus->luoja = Auth::user()->id;
                $kuvaTutkimus->ark_kuva_id = $entity->id;
                $kuvaTutkimus->ark_tutkimus_id = $tutkimus->id;
                $kuvaTutkimus->jarjestys = $maxJarjestys;
                $kuvaTutkimus->save();
                break;
            case 15: //Kohde
                $maxJarjestys = DB::table('ark_kuva_kohde')->where('ark_kohde_id', '=', $request->get('entiteetti_id'))->max('jarjestys')+1;
                $kohde = Kohde::find($request->get('entiteetti_id'));
                $kuvaKohde = new ArkKuvaKohde();
                $kuvaKohde->luoja = Auth::user()->id;
                $kuvaKohde->ark_kuva_id = $entity->id;
                $kuvaKohde->ark_kohde_id = $kohde->id;
                $kuvaKohde->jarjestys = $maxJarjestys;
                $kuvaKohde->save();
                break;
            case 16: // Tutkimusalue
                $maxJarjestys = DB::table('ark_kuva_tutkimusalue')->where('ark_tutkimusalue_id', '=', $request->get('entiteetti_id'))->max('jarjestys')+1;
                $tutkimusalue = Tutkimusalue::find($request->get('entiteetti_id'));
                $kuvaTutkimusalue = new ArkKuvaTutkimusalue();
                $kuvaTutkimusalue->luoja = Auth::user()->id;
                $kuvaTutkimusalue->ark_kuva_id = $entity->id;
                $kuvaTutkimusalue->ark_tutkimusalue_id = $tutkimusalue->id;
                $kuvaTutkimusalue->jarjestys = $maxJarjestys;
                $kuvaTutkimusalue->save();
                break;
            case 19: // Röntgenkuva
                $maxJarjestys = DB::table('ark_kuva_rontgenkuva')->where('ark_rontgenkuva_id', '=', $request->get('entiteetti_id'))->max('jarjestys')+1;
                $rontgenkuva = Rontgenkuva::find($request->get('entiteetti_id'));
                $kuvaRontgen = new ArkKuvaRontgenkuva();
                $kuvaRontgen->luoja = Auth::user()->id;
                $kuvaRontgen->ark_kuva_id = $entity->id;
                $kuvaRontgen->ark_rontgenkuva_id = $rontgenkuva->id;
                $kuvaRontgen->jarjestys = $maxJarjestys;
                $kuvaRontgen->save();
                break;
            case 22: // Kuntoraportti
                $maxJarjestys = DB::table('ark_kuva_kuntoraportti')->where('ark_kuntoraportti_id', '=', $request->get('entiteetti_id'))->max('jarjestys')+1;
                $kuntoraportti = ArkKuntoraportti::find($request->get('entiteetti_id'));
                $kuvaKuntoraportti = new ArkKuvaKuntoraportti();
                $kuvaKuntoraportti->luoja = Auth::user()->id;
                $kuvaKuntoraportti->ark_kuva_id = $entity->id;
                $kuvaKuntoraportti->ark_kuntoraportti_id = $kuntoraportti->id;
                $kuvaKuntoraportti->jarjestys = $maxJarjestys;
                $kuvaKuntoraportti->save();
                break;
        }
    }

    // TODO: Tee järkevämmäksi.
    private function createThumbnails($file_path, $file_name, $file_fullname) {
        $thumb_extension = 'jpg';
        //Large
        $img = Image::make($file_fullname)->encode('jpg');
        try {
            $img->orientate();
        } catch (Exception $e) {
            // Log for details
            Log::debug($e);
        }
        $img_large = ArkKuva::createThumbnail($img, intval(explode(",",config('app.image_thumb_large'))[0]));
        $img_large->save($file_path.$file_name."_LARGE.".$thumb_extension);

        //Medium
        $img = Image::make($file_fullname)->encode('jpg');
        try {
            $img->orientate();
        } catch (Exception $e) {
            // Log for details
            Log::debug($e);
        }
        $img_medium = ArkKuva::createThumbnail($img, intval(explode(",",config('app.image_thumb_medium'))[0]));
        $img_medium->save($file_path.$file_name."_MEDIUM.".$thumb_extension);

        //Small
        $img = Image::make($file_fullname)->encode('jpg');
        try {
            $img->orientate();
        } catch (Exception $e) {
            // Log for details
            Log::debug($e);
        }
        $img_small = ArkKuva::createThumbnail($img, intval(explode(",",config('app.image_thumb_small'))[0]));
        $img_small->save($file_path.$file_name."_SMALL.".$thumb_extension);

        //Tiny
        $img = Image::make($file_fullname)->encode('jpg');
        try {
            $img->orientate();
        } catch (Exception $e) {
            // Log for details
            Log::debug($e);
        }
        $img_tiny = ArkKuva::createThumbnail($img, intval(explode(",",config('app.image_thumb_tiny'))[0]));
        $img_tiny->save($file_path.$file_name."_TINY.".$thumb_extension);
    }

    /*
     * Fiksataan löydöt, näytteet, yksiköt, kohteet ja tutkimusalueet suoriksi listoiksi
     */
    private function muodostaLinkit($entity) {
        $tmpLoydot = [];
        foreach($entity->kuvaloydot as $kl) {
            if($kl->loyto) {
                array_push($tmpLoydot, $kl->loyto);
            }
        }
        $tmpNaytteet = [];
        foreach($entity->kuvanaytteet as $kn) {
            if($kn->nayte) {
                array_push($tmpNaytteet, $kn->nayte);
            }
        }
        $tmpYksikot = [];
        foreach($entity->kuvayksikot as $ky) {
            if($ky->yksikko) {
                array_push($tmpYksikot, $ky->yksikko);
            }
        }
        $tmpKohteet = [];
        foreach($entity->kuvakohteet as $kk) {
            // Poistetun kohteen linkki jää kantaan, mutta relaatio palauttaa null
            if($kk->kohde) {
                array_push($tmpKohteet, $kk->kohde);
            }
        }
        $tmpTutkimusalueet = [];
        foreach($entity->kuvatutkimusalueet as $kt) {
            // Poistetun tutkimusalueen linkki jää kantaan, mutta relaatio palauttaa null
            if($kt->tutkimusalue) {
                array_push($tmpTutkimusalueet, $kt->tutkimusalue);
            }
        }
        $entity->loydot = $tmpLoydot;
        $entity->naytteet = $tmpNaytteet;
        $entity->yksikot = $tmpYksikot;
        $entity->kohteet = $tmpKohteet;
        $entity->tutkimusalueet = $tmpTutkimusalueet;
        unset($entity->kuvaloydot);
        unset($entity->kuvanaytteet);
        unset($entity->kuvayksikot);
        unset($entity->kuvakohteet);
        unset($entity->kuvatutkimusalueet);
    }

    /*
     * Asettaa ikkunan entiteetin (entiteetti_tyyppi, entiteetti_id) tunnistekuvan. Ilman entiteettiä tunnistekuva ohitetaan.
     * true asettaa osoittimen tähän kuvaan, false poistaa sen vain jos se osoittaa tähän kuvaan.
     */
    private function paivitaTunnistekuva($kuvaId, $request) {
        $ikkuna = $this->ikkunanEntiteetti($request);
        if(!$ikkuna || !$request->has('tunnistekuva')) {
            return;
        }

        // POST-lomakkeelta arvo tulee merkkijonona
        $onTunnistekuva = filter_var($request->input('tunnistekuva'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if(is_null($onTunnistekuva)) {
            return;
        }

        ArkKuva::asetaTunnistekuva($kuvaId, $ikkuna[0], $ikkuna[1], $onTunnistekuva);
    }

    /*
     * Ikkunan entiteetti [entiteetti_tyyppi, entiteetti_id], jos se on tunnistekuvallinen. Muuten null.
     */
    private function ikkunanEntiteetti($request) {
        $tyyppi = filter_var($request->input('entiteetti_tyyppi'), FILTER_VALIDATE_INT);
        $entiteettiId = filter_var($request->input('entiteetti_id'), FILTER_VALIDATE_INT);

        if($tyyppi === false || $entiteettiId === false || !array_key_exists($tyyppi, ArkKuva::TUNNISTEKUVA_ENTITEETIT)) {
            return null;
        }
        return [$tyyppi, $entiteettiId];
    }

    /*
     * Kuvan tunnistekuva-kenttä lasketaan ikkunan entiteetin osoittimesta. Haussa kentällä ei ole yhtä merkitystä, joten false.
     * Tutkimusalueen, röntgenkuvan ja kuntoraportin ikkunoissa jää vanha ark_kuva.tunnistekuva.
     */
    private function asetaTunnistekuvaKentta($entities, $request) {
        $annettu = function($kentta) use ($request) {
            return $request->input($kentta) && $request->input($kentta) !== 'null';
        };

        if($request->input("searchPage") == 'true') {
            $tunnistekuvaId = null;
        } else if($annettu('ark_loyto_id')) {
            $tunnistekuvaId = ArkKuva::tunnistekuvaId(17, $request->input('ark_loyto_id'));
        } else if($annettu('ark_nayte_id')) {
            $tunnistekuvaId = ArkKuva::tunnistekuvaId(18, $request->input('ark_nayte_id'));
        } else if($annettu('ark_yksikko_id')) {
            $tunnistekuvaId = ArkKuva::tunnistekuvaId(13, $request->input('ark_yksikko_id'));
        } else if($request->input('yksikkotunnus')) {
            // Tunnuksella voi osua useaan yksikköön
            $tunnistekuvaId = null;
        } else if($annettu('ark_tutkimusalue_id') || $annettu('ark_rontgenkuva_id') || $annettu('ark_kuntoraportti_id')) {
            return;
        } else if($annettu('ark_kohde_id')) {
            $tunnistekuvaId = ArkKuva::tunnistekuvaId(15, $request->input('ark_kohde_id'));
        } else if($annettu('ark_tutkimus_id')) {
            $tunnistekuvaId = ArkKuva::tunnistekuvaId(14, $request->input('ark_tutkimus_id'));
        } else {
            return;
        }

        foreach($entities as $entity) {
            $entity->tunnistekuva = !is_null($tunnistekuvaId) && $entity->id == $tunnistekuvaId;
        }
    }

    /*
     * Suodatetaan luetteloitu vs luetteloimattomat kuvat
     */
    private function suodataLuetteloidut($entities, $luetteloitu, $request)
    {
        for ($i = sizeOf($entities) - 1; $i >= 0; $i --) {

            if ($luetteloitu) {
                // Poistetaan listasta kuvat jotka ovat luetteloimattomia
                if (strlen($entities[$i]->luettelointinumero) === 0) {
                    unset($entities[$i]);
                }
            } else {
                // Poistetaan listasta kuvat jotka ovat luetteloituja
                if (strlen($entities[$i]->luettelointinumero) > 0) {
                    unset($entities[$i]);
                }
            }
        }

        // Löytöjen kuvista tutkitaan konservointivaihe erikseen
        for ($j = sizeOf($entities) - 1; $j >= 0; $j --) {

            if ($luetteloitu && $request->input("loyto") == 'true') {

                // Poistetaan listasta kuvat jotka ovat luetteloituja
                if (strlen($entities[$j]->luettelointinumero) > 0) {
                    unset($entities[$j]);
                } else {

                    // Poistetaan listasta kuvat joita ei näytetä löydön sivulla
                    if (strlen($entities[$j]->konservointivaihe) > 0) {
                        // Paitsi tunnistekuva
                        if (! $entities[$j]->tunnistekuva) {
                            unset($entities[$j]);
                        }
                    }
                }
            }
        }
    }

}

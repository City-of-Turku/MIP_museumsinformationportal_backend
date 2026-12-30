<?php

use App\Utils;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 26841: Uusi löydön ja näytteen tapahtumatyyppi "Sijainti muutettu" ja edellisen sijainnin
 * tallennus tapahtumaan.
 *
 * Tapahtumatyypin id on kiinteä, jotta backendin vakiot (LoytoTapahtuma::SIJAINTI_MUUTETTU,
 * NayteTapahtuma::SIJAINTI_MUUTETTU) ja frontin enumit täsmäävät kaikissa ympäristöissä.
 * Tyyppiä ei kytketä tilaan (ark_loyto_tila_tapahtuma / ark_nayte_tila_tapahtuma), koska
 * sijainnin muutos ei muuta tilaa.
 */
class ArkSijaintiMuutettuTapahtuma extends Migration
{
    private $tapahtumatyypit = [
        'ark_loyto_tapahtuma' => 13,
        'ark_nayte_tapahtuma' => 10,
    ];

    private $tapahtumataulut = ['ark_loyto_tapahtumat', 'ark_nayte_tapahtumat'];

    const NIMI_FI = 'Sijainti muutettu';
    const NIMI_SE = 'Placering ändrad';
    const NIMI_EN = 'Location changed';

    public function up()
    {
        try {
            DB::beginTransaction();
            Utils::setDBUserAsSystem();

            foreach ($this->tapahtumatyypit as $taulu => $id) {
                $olemassa = DB::table($taulu)->where('id', $id)->first();

                if ($olemassa) {
                    // Sallitaan uudelleenajo, mutta ei ylikirjoiteta muuta tyyppiä
                    if ($olemassa->nimi_fi !== self::NIMI_FI) {
                        throw new Exception("$taulu: id $id on jo käytössä ('$olemassa->nimi_fi')");
                    }
                    continue;
                }

                DB::table($taulu)->insert([
                    'id' => $id,
                    'nimi_fi' => self::NIMI_FI,
                    'nimi_se' => self::NIMI_SE,
                    'nimi_en' => self::NIMI_EN,
                    'aktiivinen' => true,
                    'luoja' => Utils::getSystemUserId(),
                ]);

                // Kiinteä id ohittaa sekvenssin, joten siirretään sekvenssi suurimpaan id:hen
                DB::statement("SELECT setval('{$taulu}_id_seq', (SELECT max(id) FROM $taulu))");
            }

            foreach ($this->tapahtumataulut as $taulu) {
                Schema::table($taulu, function (Blueprint $table) use ($taulu) {
                    if (!Schema::hasColumn($taulu, 'edellinen_sailytystila')) {
                        $table->text('edellinen_sailytystila')->nullable();
                    }
                    if (!Schema::hasColumn($taulu, 'edellinen_hyllypaikka')) {
                        $table->text('edellinen_hyllypaikka')->nullable();
                    }
                });
            }
        } catch (Exception $e) {
            DB::rollback();
            print "----------- Migration 'ark_sijainti_muutettu_tapahtuma' failed.\n";
            throw $e;
        }

        DB::commit();
    }

    public function down()
    {
        try {
            DB::beginTransaction();
            Utils::setDBUserAsSystem();

            foreach ($this->tapahtumataulut as $taulu) {
                Schema::table($taulu, function (Blueprint $table) {
                    $table->dropColumn(['edellinen_sailytystila', 'edellinen_hyllypaikka']);
                });
            }

            // Tapahtumatyyppi poistetaan vain, jos yksikään tapahtuma ei viittaa siihen.
            // Muuten rivi jää, jotta tapahtumahistoria säilyy.
            $viittaukset = [
                'ark_loyto_tapahtuma' => ['ark_loyto_tapahtumat', 'ark_loyto_tapahtuma_id'],
                'ark_nayte_tapahtuma' => ['ark_nayte_tapahtumat', 'ark_nayte_tapahtuma_id'],
            ];
            foreach ($this->tapahtumatyypit as $taulu => $id) {
                [$tapahtumataulu, $sarake] = $viittaukset[$taulu];
                if (!DB::table($tapahtumataulu)->where($sarake, $id)->exists()) {
                    DB::table($taulu)->where('id', $id)->where('nimi_fi', self::NIMI_FI)->delete();
                }
            }
        } catch (Exception $e) {
            DB::rollback();
            print "----------- Migration 'ark_sijainti_muutettu_tapahtuma' rollback failed.\n";
            throw $e;
        }

        DB::commit();
    }
}

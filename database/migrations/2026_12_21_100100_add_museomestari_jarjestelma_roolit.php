<?php

use App\Utils;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 26841: Arkeologian uusi rooli 'museomestari'.
 * Museomestari näkee arkeologiassa saman kuin tutkija, mutta ei luo, muokkaa eikä poista.
 * Kopioidaan tutkijan arkeologia-rivit: katselu sellaisenaan, luonti/muokkaus/poisto = false.
 * Sijainnin muutos sallitaan erikseen koodissa (Kayttaja::voiMuuttaaSijaintia).
 */
class AddMuseomestariJarjestelmaRoolit extends Migration
{
    public function up()
    {
        try {
            DB::beginTransaction();
            // Audit-triggeri vaatii application.userid:n
            Utils::setDBUserAsSystem();

            DB::statement("
                INSERT INTO jarjestelma_roolit (katselu, luonti, muokkaus, poisto, entiteetti, rooli, osio)
                SELECT t.katselu, false, false, false, t.entiteetti, 'museomestari', t.osio
                FROM jarjestelma_roolit t
                WHERE t.rooli = 'tutkija'
                  AND t.osio = 'arkeologia'
                  AND NOT EXISTS (
                      SELECT 1 FROM jarjestelma_roolit m
                      WHERE m.rooli = 'museomestari'
                        AND m.osio = t.osio
                        AND m.entiteetti = t.entiteetti
                  )
            ");
        } catch (Exception $e) {
            DB::rollback();
            print "----------- Migration 'add_museomestari_jarjestelma_roolit' failed.\n";
            throw $e;
        }

        DB::commit();
    }

    public function down()
    {
        try {
            DB::beginTransaction();
            Utils::setDBUserAsSystem();

            DB::table('jarjestelma_roolit')
                ->where('rooli', 'museomestari')
                ->where('osio', 'arkeologia')
                ->delete();
        } catch (Exception $e) {
            DB::rollback();
            print "----------- Migration 'add_museomestari_jarjestelma_roolit' rollback failed.\n";
            throw $e;
        }

        DB::commit();
    }
}

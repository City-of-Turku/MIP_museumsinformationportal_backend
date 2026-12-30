<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 26841: Arkeologian uusi rooli 'museomestari'.
 * Lisätään arvo enum-tyyppiin jarjestelma_rooli.
 *
 * Ajetaan transaktion ulkopuolella: uutta enum-arvoa ei voi käyttää samassa transaktiossa,
 * jossa se lisätään. Rivit jarjestelma_roolit-tauluun lisätään siksi erillisessä migraatiossa
 * (2026_12_21_100100_add_museomestari_jarjestelma_roolit).
 */
class AddMuseomestariToJarjestelmaRooli extends Migration
{
    public $withinTransaction = false;

    public function up()
    {
        DB::statement("ALTER TYPE jarjestelma_rooli ADD VALUE IF NOT EXISTS 'museomestari'");
    }

    public function down()
    {
        // Enum-arvoa ei voi poistaa PostgreSQL:ssä ilman tyypin uudelleenluontia, joten arvo jää.
        // Museomestarin rivit poistetaan migraation 2026_12_21_100100 down():ssa.
    }
}

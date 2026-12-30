<?php

namespace App\Ark;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Model kohteen ja tutkimuksen välitaululle
 */
class KohdeTutkimus extends Model
{
    protected $table = "ark_kohde_tutkimus";
    protected $fillable = array('ark_kohde_id', 'ark_tutkimus_id');
    public $timestamps = false;

    /**
     * Synkronoi tutkimuksen kohdelinkit: vain poistuneet poistetaan ja uudet lisätään.
     */
    public static function paivita_kohde_tutkimus($ark_tutkimus_id, array $kohde_idt) {

        $idt = array_values(array_unique(array_map('intval', array_filter($kohde_idt))));

        DB::table('ark_kohde_tutkimus')
            ->where('ark_tutkimus_id', $ark_tutkimus_id)
            ->whereNotIn('ark_kohde_id', $idt)
            ->delete();

        $nykyiset = self::where('ark_tutkimus_id', $ark_tutkimus_id)->pluck('ark_kohde_id')->all();

        foreach (array_diff($idt, $nykyiset) as $kohde_id) {
            $kohdeTutkimus = new KohdeTutkimus();
            $kohdeTutkimus->ark_kohde_id = $kohde_id;
            $kohdeTutkimus->ark_tutkimus_id = $ark_tutkimus_id;
            $kohdeTutkimus->save();
        }
    }

    public function tutkimus() {
        return $this->belongsTo('App\Ark\Tutkimus', 'id', 'ark_tutkimus_id');
    }

}

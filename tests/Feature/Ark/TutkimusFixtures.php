<?php

namespace Tests\Feature\Ark;

use App\Kayttaja;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait TutkimusFixtures
{
    private function tutkimusaluePolygon(): array
    {
        return [[22.26, 60.45], [22.27, 60.45], [22.27, 60.455], [22.26, 60.455], [22.26, 60.45]];
    }

    private function polygonText(array $points): string
    {
        return implode(', ', array_map(fn ($p) => $p[0] . ' ' . $p[1], $points));
    }

    private function unusedDigikuvaPaanumero(): string
    {
        do {
            $paanumero = '9999:' . random_int(100, 999999);
        } while (DB::table('ark_kuva')->where('luettelointinumero', 'like', "DT$paanumero:%")->exists()
            || DB::table('ark_tutkimus')->where('digikuva_paanumero', $paanumero)->exists());

        return $paanumero;
    }

    private function createTutkimus(Kayttaja $user, array $properties = []): array
    {
        $tutkimus = [
            'nimi' => 'Testitutkimus ' . Str::random(10),
            'digikuva_paanumero' => $this->unusedDigikuvaPaanumero(),
        ];

        $tutkimus['id'] = $this->postJson('/api/tutkimus', ['properties' => array_merge([
            'nimi' => $tutkimus['nimi'],
            'tutkimuslaji' => ['id' => $this->lookup('ark_tutkimuslaji', 'nimi_fi', 'Kaivaus')],
            'digikuva_paanumero' => $tutkimus['digikuva_paanumero'],
            'valmis' => false,
            'julkinen' => false,
        ], $properties)], $this->authHeaders($user))
            ->assertOk()
            ->json('data.properties.id');

        return $tutkimus;
    }

    private function createTutkimusalue(Kayttaja $user, int $tutkimusId): int
    {
        return $this->postJson('/api/tutkimusalue', ['properties' => [
            'ark_tutkimus_id' => $tutkimusId,
            'nimi' => 'Testialue',
            'sijainti' => $this->polygonText($this->tutkimusaluePolygon()),
        ]], $this->authHeaders($user))
            ->assertOk()
            ->json('data.properties.id');
    }

    private function createYksikko(Kayttaja $user, int $tutkimusId, int $tutkimusalueId): int
    {
        return $this->postJson('/api/tutkimusalue/yksikko', ['properties' => [
            'ark_tutkimus_id' => $tutkimusId,
            'ark_tutkimusalue_id' => $tutkimusalueId,
            'yksikkotunnus' => 'TESTI1',
            'yksikon_numero' => 1,
            'yksikkotyyppi' => ['id' => $this->firstLiveId('yksikko_tyyppi')],
            'kuvaus' => 'Testiyksikkö',
        ]], $this->authHeaders($user))
            ->assertOk()
            ->json('data.properties.id');
    }

    private function createLoyto(Kayttaja $user, int $tutkimusId, int $yksikkoId): int
    {
        return $this->postJson('/api/loyto', ['properties' => [
            'ark_tutkimus_id' => $tutkimusId,
            'ark_tutkimusalue_yksikko_id' => $yksikkoId,
            'luettelointinumero' => 'TESTI:1:',
            'materiaalikoodi' => ['id' => $this->firstLiveId('ark_loyto_materiaalikoodi')],
            'loydon_tila_id' => $this->lookup('ark_loyto_tila', 'nimi_fi', 'Luetteloitu'),
            'kuvaus' => 'Testilöytö',
        ]], $this->authHeaders($user))
            ->assertOk()
            ->json('data.properties.id');
    }

    private function createChain(Kayttaja $user): array
    {
        $tutkimus = $this->createTutkimus($user);
        $tutkimusalueId = $this->createTutkimusalue($user, $tutkimus['id']);
        $yksikkoId = $this->createYksikko($user, $tutkimus['id'], $tutkimusalueId);

        return [
            'tutkimus' => $tutkimus,
            'tutkimusalue_id' => $tutkimusalueId,
            'yksikko_id' => $yksikkoId,
            'loyto_id' => $this->createLoyto($user, $tutkimus['id'], $yksikkoId),
        ];
    }
}

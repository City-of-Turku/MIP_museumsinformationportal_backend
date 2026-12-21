<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Feature\Ark\KohdeFixtures;
use Tests\TestCase;

class ReittiTest extends TestCase
{
    use KohdeFixtures;

    public function test_reitti_is_listed_as_linestring_until_deleted(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $headers = $this->authHeaders($user);
        $kohdeId = $this->createKohde($user);
        $pisteet = [
            ['lon' => 239700, 'lat' => 6710900],
            ['lon' => 239800, 'lat' => 6711000],
            ['lon' => 239900, 'lat' => 6711050],
        ];

        $id = $this->postJson('/api/reitti', [
            'entiteetti_tyyppi' => 'Kohde',
            'entiteetti_id' => $kohdeId,
            'pisteet' => $pisteet,
        ], $headers)
            ->assertOk()
            ->json('data.properties.id');

        $features = $this->getJson("/api/reitti/Kohde/$kohdeId", $headers)
            ->assertOk()
            ->json('data.features');
        $this->assertCount(1, $features);
        $this->assertSame($id, $features[0]['properties']['id']);
        $this->assertSame('LineString', $features[0]['geometry']['type']);

        $wkt = 'LINESTRING(' . implode(',', array_map(fn ($p) => $p['lon'] . ' ' . $p['lat'], $pisteet)) . ')';
        $expected = json_decode(DB::selectOne(
            'select ST_AsGeoJSON(ST_Transform(ST_GeomFromText(?, 3067), ?::int)) as g',
            [$wkt, (int) config('app.json_srid')]
        )->g, true)['coordinates'];
        $coordinates = $features[0]['geometry']['coordinates'];
        $this->assertCount(count($expected), $coordinates);
        foreach ($expected as $i => $point) {
            $this->assertEqualsWithDelta($point[0], $coordinates[$i][0], 0.000001);
            $this->assertEqualsWithDelta($point[1], $coordinates[$i][1], 0.000001);
        }

        $this->deleteJson("/api/reitti/$id", [], $headers)->assertOk();

        $this->getJson("/api/reitti/Kohde/$kohdeId", $headers)
            ->assertOk()
            ->assertJsonCount(0, 'data.features');
        $this->assertNotNull(DB::table('reitti')->where('id', $id)->value('poistettu'));
    }
}

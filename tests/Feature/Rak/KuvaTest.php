<?php

namespace Tests\Feature\Rak;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KuvaTest extends TestCase
{
    use KiinteistoFixtures;

    private function thumbSize(string $size): int
    {
        $value = config("app.image_thumb_$size");
        $this->assertNotEmpty($value, "config('app.image_thumb_$size') is not set (IMAGE_THUMB_" . strtoupper($size) . ' in .env).');

        return intval(explode(',', $value)[0]);
    }

    public function test_paakayttaja_uploads_edits_and_deletes_kiinteisto_kuva(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $headers = $this->authHeaders($user);
        $kiinteistoId = $this->createKiinteisto($user);

        $sizes = [];
        foreach (['large', 'medium', 'small', 'tiny'] as $size) {
            $sizes[$size] = $this->thumbSize($size);
        }
        $width = $sizes['large'] + 400;
        $height = intdiv($width * 3, 4);

        $id = $this->post('/api/kuva', [
            'tiedosto' => UploadedFile::fake()->image('testikuva.jpg', $width, $height),
            'entiteetti_tyyppi' => 1,
            'entiteetti_id' => $kiinteistoId,
            'otsikko' => 'Testikuva',
        ], $headers)
            ->assertOk()
            ->json('data.properties.id');
        $this->assertNotNull($id);

        $kuva = DB::table('kuva')->where('id', $id)->first();
        $this->assertNotNull($kuva);
        $this->assertTrue(DB::table('kuva_kiinteisto')->where('kuva_id', $id)->where('kiinteisto_id', $kiinteistoId)->exists());

        $dir = storage_path(config('app.image_upload_path')) . $kuva->polku;
        $base = pathinfo($kuva->nimi, PATHINFO_FILENAME);
        $this->assertFileExists($dir . $kuva->nimi);
        foreach ($sizes as $size => $expected) {
            $thumb = $dir . $base . '_' . strtoupper($size) . '.jpg';
            $this->assertFileExists($thumb);
            [$w, $h] = getimagesize($thumb);
            $this->assertSame($expected, max($w, $h), "Longer side of the $size thumbnail.");
        }

        $this->putJson("/api/kuva/$id", ['otsikko' => 'Muokattu otsikko'], $headers)->assertOk();
        $this->assertSame('Muokattu otsikko', DB::table('kuva')->where('id', $id)->value('otsikko'));

        $this->deleteJson("/api/kuva/$id?entiteetti_id=$kiinteistoId&entiteetti_tyyppi=1", [], $headers)->assertOk();

        $kuva = DB::table('kuva')->where('id', $id)->first();
        $this->assertNotNull($kuva->poistettu);
        $this->assertSame($user->id, $kuva->poistaja);
        $this->assertFalse(DB::table('kuva_kiinteisto')->where('kuva_id', $id)->exists());
    }
}

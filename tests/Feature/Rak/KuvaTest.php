<?php

namespace Tests\Feature\Rak;

use App\Kayttaja;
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

    private function uploadKuva(Kayttaja $user, UploadedFile $file): object
    {
        $kiinteistoId = $this->createKiinteisto($user);

        $id = $this->post('/api/kuva', [
            'tiedosto' => $file,
            'entiteetti_tyyppi' => 1,
            'entiteetti_id' => $kiinteistoId,
            'otsikko' => 'Testikuva',
        ], $this->authHeaders($user))
            ->assertOk()
            ->json('data.properties.id');
        $this->assertNotNull($id);

        return DB::table('kuva')->where('id', $id)->first();
    }

    private function thumbDimensions(object $kuva, string $size): array
    {
        $thumb = storage_path(config('app.image_upload_path')) . $kuva->polku
            . pathinfo($kuva->nimi, PATHINFO_FILENAME) . '_' . strtoupper($size) . '.jpg';
        $this->assertFileExists($thumb);

        return array_slice(getimagesize($thumb), 0, 2);
    }

    // JPEG with an EXIF APP1 segment holding only the Orientation tag.
    private function jpegWithOrientation(int $width, int $height, int $orientation): string
    {
        ob_start();
        imagejpeg(imagecreatetruecolor($width, $height));
        $jpeg = ob_get_clean();

        $tiff = "MM\x00\x2A" . pack('N', 8) . pack('n', 1)
            . pack('nnNnn', 0x0112, 3, 1, $orientation, 0) . pack('N', 0);
        $app1 = "\xFF\xE1" . pack('n', strlen($tiff) + 8) . "Exif\x00\x00" . $tiff;

        return substr($jpeg, 0, 2) . $app1 . substr($jpeg, 2);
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

    public function test_exif_orientation_is_applied_to_thumbnails(): void
    {
        $this->assertTrue(function_exists('exif_read_data'), 'The PHP exif extension is required.');

        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $width = $this->thumbSize('large') + 400;
        $height = intdiv($width * 3, 4);

        $kuva = $this->uploadKuva($user, UploadedFile::fake()->createWithContent(
            'kaannetty.jpg',
            $this->jpegWithOrientation($width, $height, 6)
        ));

        foreach (['large', 'medium', 'small', 'tiny'] as $size) {
            [$w, $h] = $this->thumbDimensions($kuva, $size);
            $this->assertGreaterThan($w, $h, "The $size thumbnail is portrait.");
            $this->assertSame($this->thumbSize($size), $h, "Longer side of the $size thumbnail.");
        }
    }

    public function test_small_image_is_not_enlarged(): void
    {
        $user = $this->makeUser('pääkäyttäjä', 'pääkäyttäjä');
        $width = intdiv($this->thumbSize('tiny'), 2);
        $height = intdiv($width * 3, 4);

        $kuva = $this->uploadKuva($user, UploadedFile::fake()->image('pieni.jpg', $width, $height));

        foreach (['large', 'medium', 'small', 'tiny'] as $size) {
            $this->assertSame([$width, $height], $this->thumbDimensions($kuva, $size), "Size of the $size thumbnail.");
        }
    }
}

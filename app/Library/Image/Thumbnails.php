<?php

namespace App\Library\Image;

use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;
use InvalidArgumentException;

class Thumbnails
{
    private const SIZES = ['large', 'medium', 'small', 'tiny'];

    public static function manager(): ImageManager
    {
        $driver = match (config('image.driver')) {
            'gd' => GdDriver::class,
            'imagick' => ImagickDriver::class,
            default => throw new InvalidArgumentException("Unsupported image driver '" . config('image.driver') . "'."),
        };

        return new ImageManager($driver, autoOrientation: true);
    }

    public static function create(string $sourcePath, string $dir, string $baseName): void
    {
        $manager = self::manager();

        foreach (self::SIZES as $size) {
            $px = intval(explode(',', config("app.image_thumb_$size"))[0]);

            $manager->decodePath($sourcePath)
                ->scaleDown($px, $px)
                ->save($dir . $baseName . '_' . strtoupper($size) . '.jpg', quality: 90);
        }
    }
}

<?php
declare(strict_types=1);

namespace App;

/** Safely download, validate, resize and normalize a remote catalog image. */
final class ImageProcessor
{
    private const MAX_BYTES = 20971520;
    private const MAX_PIXELS = 24000000;
    private const MAX_EDGE = 1600;

    public static function process(string $url, string $directory): array
    {
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException('Image storage is unavailable');
        }
        $download=tempnam($directory,'.image-source-');
        $outputTemp=null;
        if($download===false) throw new \RuntimeException('Cannot create image temp file');
        try {
            SupplierFeedDownloader::download($url,$download,self::MAX_BYTES);
            $size=@getimagesize($download);
            if(!is_array($size)||empty($size[0])||empty($size[1])) throw new \RuntimeException('Remote file is not a valid image');
            $width=(int)$size[0]; $height=(int)$size[1]; $type=(int)($size[2]??0);
            if(($width*$height)>self::MAX_PIXELS) throw new \RuntimeException('Image dimensions exceed the processing limit');
            $extensions=[IMAGETYPE_JPEG=>'jpg',IMAGETYPE_PNG=>'png',IMAGETYPE_GIF=>'gif',IMAGETYPE_WEBP=>'webp'];
            if(!isset($extensions[$type])) throw new \RuntimeException('Unsupported image format');
            if(!function_exists('imagecreatefromstring')) throw new \RuntimeException('GD image support is unavailable');
            $data=file_get_contents($download);
            if(!is_string($data)) throw new \RuntimeException('Cannot read downloaded image');
            // GD decodes only the first GIF frame. Keep animated supplier GIFs intact.
            if($type===IMAGETYPE_GIF&&substr_count($data,"\x21\xF9\x04")>1) {
                $filename='p'.substr(hash('sha256',$url),0,16).'.gif';
                $finalPath=rtrim($directory,'/').'/'.$filename;
                $outputTemp=tempnam($directory,'.image-output-');
                if($outputTemp===false||!copy($download,$outputTemp)||!@rename($outputTemp,$finalPath)) throw new \RuntimeException('Cannot save processed image');
                $outputTemp=null; @chmod($finalPath,0644);
                return ['path'=>$finalPath,'filename'=>$filename,'url'=>'/media/images/'.$filename,'width'=>$width,'height'=>$height,'format'=>'GIF','bytes'=>(int)filesize($finalPath)];
            }
            $source=@imagecreatefromstring($data);
            unset($data);
            if(!$source) throw new \RuntimeException('Image decoder rejected the file');

            $scale=min(1,self::MAX_EDGE/max($width,$height));
            $outWidth=max(1,(int)round($width*$scale)); $outHeight=max(1,(int)round($height*$scale));
            $output=imagecreatetruecolor($outWidth,$outHeight);
            if(!$output) { imagedestroy($source); throw new \RuntimeException('Cannot allocate image output'); }
            if(in_array($type,[IMAGETYPE_PNG,IMAGETYPE_GIF,IMAGETYPE_WEBP],true)) {
                imagealphablending($output,false);
                imagesavealpha($output,true);
                $transparent=imagecolorallocatealpha($output,0,0,0,127);
                imagefilledrectangle($output,0,0,$outWidth,$outHeight,$transparent);
            }
            if(!imagecopyresampled($output,$source,0,0,0,0,$outWidth,$outHeight,$width,$height)) {
                imagedestroy($source); imagedestroy($output); throw new \RuntimeException('Image resize failed');
            }
            imagedestroy($source);

            $useWebp=function_exists('imagewebp');
            $extension=$useWebp?'webp':$extensions[$type];
            $filename='p'.substr(hash('sha256',$url),0,16).'.'.$extension;
            $finalPath=rtrim($directory,'/').'/'.$filename;
            $outputTemp=tempnam($directory,'.image-output-');
            if($outputTemp===false) { imagedestroy($output); throw new \RuntimeException('Cannot create output temp file'); }
            if($useWebp) $written=@imagewebp($output,$outputTemp,82);
            else $written=match($type) {
                IMAGETYPE_JPEG => @imagejpeg($output,$outputTemp,88),
                IMAGETYPE_PNG => @imagepng($output,$outputTemp,6),
                IMAGETYPE_GIF => @imagegif($output,$outputTemp),
                default => false,
            };
            imagedestroy($output);
            if(!$written||!is_file($outputTemp)||filesize($outputTemp)<1) throw new \RuntimeException('Image encoding failed');
            if(!@rename($outputTemp,$finalPath)) throw new \RuntimeException('Cannot save processed image');
            $outputTemp=null; @chmod($finalPath,0644);
            return ['path'=>$finalPath,'filename'=>$filename,'url'=>'/media/images/'.$filename,'width'=>$outWidth,'height'=>$outHeight,'format'=>strtoupper($extension),'bytes'=>(int)filesize($finalPath)];
        } finally {
            if(is_file($download)) @unlink($download);
            if($outputTemp&&is_file($outputTemp)) @unlink($outputTemp);
        }
    }
}

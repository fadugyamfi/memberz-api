<?php

namespace App\Services;

use App\Http\Requests\OrganisationLogoRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Facades\Image;

/**
 * Handles the saving of uploaded profile images either from a Base64 encoded string
 * or from file and creates a thumbnail image along side the original
 */
class OrganisationLogoUploadService
{

    public function handle(OrganisationLogoRequest $request) {
        if( $request->input('image_base64') ) {
            return $this->handleBase64Image($request);
        }

        return $this->handleFileImage($request);
    }

    private function handleBase64Image(OrganisationLogoRequest $request) {
        $filenametostore = "b64_" . time();
        $imagePath = $this->saveImageFromBase64($request->image_base64, 'organisation_logos', $filenametostore);
        $thumbnailPath = $this->saveImageFromBase64($request->image_base64, 'organisation_logos/thumbnail', $filenametostore);
        $thumbnailDiskPath = Storage::disk('public')->path(str_replace('storage/', '', $thumbnailPath));
        $this->createThumbnail($thumbnailDiskPath, 150, 150);

        return compact('imagePath', 'thumbnailPath', 'filenametostore');
    }

    private function handleFileImage(OrganisationLogoRequest $request) {
        // get filename with extension
        $fileNameWithExtension = $request->file('image')->getClientOriginalName();

        // get filename without extension
        $filename = pathinfo($fileNameWithExtension, PATHINFO_FILENAME);

        // get file extension
        $extension = $request->file('image')->getClientOriginalExtension();

        // filename to store
        $filenametostore = Str::snake($filename) . '_' . time() . '.' . $extension;

        $request->file('image')->storeAs('public/organisation_logos', $filenametostore);
        $request->file('image')->storeAs('public/organisation_logos/thumbnail', $filenametostore);

        $imagePath = 'storage/organisation_logos/' . $filenametostore;
        $thumbnailPath = 'storage/organisation_logos/thumbnail/' . $filenametostore;

        $thumbnailDiskPath = Storage::disk('public')->path('organisation_logos/thumbnail/' . $filenametostore);
        $this->createThumbnail($thumbnailDiskPath, 150, 150);

        return compact('imagePath', 'thumbnailPath', 'filenametostore');
    }

    /**
     * Create a thumbnail of specified size
     *
     * @param string $path path of thumbnail
     * @param int $width
     * @param int $height
     */
    public function createThumbnail($path, $width, $height)
    {
        $img = Image::make($path)->resize($width, $height, function ($constraint) {
            $constraint->aspectRatio();
        });
        $img->save($path);
    }

    /**
     * Saves an image to disk from a base64 encoded string
     */
    protected function saveImageFromBase64($param, $folder, $fileName = null) {
        if (!str_contains($param, ';base64,')) {
            throw new \InvalidArgumentException('Invalid base64 image payload.');
        }

        list($header, $content) = explode(';base64,', $param, 2);
        $tmpExtension = explode('/', $header);
        preg_match('/.([0-9]+) /', microtime(), $m);
        $fileName = $fileName ? $fileName . ".{$tmpExtension[1]}" : sprintf('img%s%s.%s', date('YmdHis'), $m[1], $tmpExtension[1]);
        $content = str_replace(' ', '+', $content);
        $decodedContent = base64_decode($content, true);

        if ($decodedContent === false) {
            throw new \InvalidArgumentException('Image source not readable: invalid base64 content.');
        }

        $storage = Storage::disk('public');

        $checkDirectory = $storage->exists($folder);

        if (!$checkDirectory) {
            $storage->makeDirectory($folder);
        }

        $storage->put($folder . '/' . $fileName, $decodedContent, 'public');

        return 'storage/' . $folder . '/' . $fileName;
    }
}

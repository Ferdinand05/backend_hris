<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CompanySettingRequest;
use App\Http\Resources\Admin\CompanySettingResource;
use App\Models\CompanySetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class CompanySettingController extends Controller
{
    private const PHOTO_DISK = 'r2';

    private const PHOTO_DIRECTORY = 'company/logo';

    /**
     * Ambil pengaturan perusahaan tunggal (baris id=1).
     *
     * Mengembalikan 200 dengan data pengaturan, atau 404 bila belum diatur.
     */
    public function show(): CompanySettingResource
    {
        $setting = CompanySetting::query()->find(1);

        if (! $setting) {
            abort(404, 'Pengaturan perusahaan belum diatur.');
        }

        return new CompanySettingResource($setting);
    }

    /**
     * Simpan pengaturan perusahaan tunggal (baris id=1, upsert), termasuk unggah logo ke Cloudflare R2 bila ada.
     *
     * Mengembalikan 200 dengan data pengaturan terbaru, atau 422 bila validasi gagal.
     */
    public function update(CompanySettingRequest $request): CompanySettingResource
    {
        $data = $request->validated();
        unset($data['photo']);

        $setting = CompanySetting::query()->firstOrNew(['id' => 1]);
        $oldLogoPath = $setting->logo_path;
        $newLogoPath = null;

        if ($request->hasFile('photo')) {
            $newLogoPath = $this->storePhoto($request->file('photo'));
            $data['logo_path'] = $newLogoPath;
        }

        try {
            $setting->fill($data);
            $setting->id = 1;
            $setting->save();
        } catch (Throwable $exception) {
            $this->deletePhoto($newLogoPath);
            throw $exception;
        }

        if ($newLogoPath !== null && $oldLogoPath !== null && $oldLogoPath !== $newLogoPath) {
            $this->deletePhoto($oldLogoPath);
        }

        // PUT bersifat upsert; selalu kembalikan 200 meski baris baru dibuat.
        $setting->wasRecentlyCreated = false;

        return new CompanySettingResource($setting);
    }

    private function storePhoto(UploadedFile $photo): string
    {
        $path = $photo->store(self::PHOTO_DIRECTORY, self::PHOTO_DISK);

        if ($path === false) {
            throw new RuntimeException('Gagal mengunggah logo perusahaan.');
        }

        return $path;
    }

    private function deletePhoto(?string $path): void
    {
        if ($path !== null) {
            Storage::disk(self::PHOTO_DISK)->delete($path);
        }
    }
}

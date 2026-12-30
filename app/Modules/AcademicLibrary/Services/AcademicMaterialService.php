<?php

declare(strict_types=1);

namespace App\Modules\AcademicLibrary\Services;

use App\Models\User;
use App\Modules\AcademicLibrary\Models\AcademicMaterial;
use App\Modules\AcademicLibrary\Models\MaterialDownload;
use App\Modules\AcademicLibrary\Models\MaterialFavorite;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AcademicMaterialService
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(User $uploader, array $attributes): AcademicMaterial
    {
        $file = $attributes['file'] ?? null;
        if (! $file instanceof UploadedFile) {
            throw new RuntimeException('A validated academic material file is required.');
        }

        $fileSize = $file->getSize();
        if ($fileSize === false) {
            throw new RuntimeException('The academic material file size could not be determined.');
        }

        $filePath = $file->store('academic_materials', 'local');
        if ($filePath === false) {
            throw new RuntimeException('The academic material file could not be stored.');
        }

        $isAdmin = $uploader->hasRole('admin');

        try {
            return DB::transaction(fn (): AcademicMaterial => AcademicMaterial::query()->create([
                'university_id' => $attributes['university_id'],
                'programme_id' => $attributes['programme_id'] ?? null,
                'course_id' => $attributes['course_id'],
                'category_id' => $attributes['category_id'],
                'uploaded_by' => $uploader->id,
                'title' => $attributes['title'],
                'description' => $attributes['description'] ?? null,
                'academic_year' => $attributes['academic_year'] ?? null,
                'file_path' => $filePath,
                'file_name' => $file->getClientOriginalName(),
                'file_type' => strtolower($file->getClientOriginalExtension()),
                'file_size' => $fileSize,
                'is_premium' => $attributes['is_premium'] ?? false,
                'status' => $isAdmin
                    ? AcademicMaterial::STATUS_APPROVED
                    : AcademicMaterial::STATUS_PENDING,
                'approved_by' => $isAdmin ? $uploader->id : null,
                'approved_at' => $isAdmin ? now() : null,
            ]));
        } catch (Throwable $exception) {
            if (! Storage::disk('local')->delete($filePath)) {
                report(new RuntimeException("Unable to remove unreferenced academic library file: {$filePath}"));
            }

            throw $exception;
        }
    }

    public function download(AcademicMaterial $material, User $user, ?string $ipAddress): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($material->file_path), 404, 'The material file is unavailable.');

        DB::transaction(function () use ($material, $user, $ipAddress): void {
            MaterialDownload::query()->create([
                'material_id' => $material->id,
                'user_id' => $user->id,
                'ip_address' => $ipAddress,
                'downloaded_at' => now(),
            ]);

            $material->increment('downloads_count');
        });

        return $disk->download($material->file_path, $material->file_name);
    }

    public function toggleFavorite(AcademicMaterial $material, User $user): bool
    {
        return DB::transaction(function () use ($material, $user): bool {
            AcademicMaterial::query()->lockForUpdate()->findOrFail($material->id);

            $favorite = MaterialFavorite::query()
                ->where('material_id', $material->id)
                ->where('user_id', $user->id)
                ->first();

            if ($favorite !== null) {
                $favorite->delete();

                return false;
            }

            MaterialFavorite::query()->create([
                'material_id' => $material->id,
                'user_id' => $user->id,
            ]);

            return true;
        });
    }
}

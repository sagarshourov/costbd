<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class StoreLogo
{
    // A missing logo key preserves the existing value, including legacy HTTPS URLs.
    public static function save(Request $request, bool $admin, callable $persist, string $prefix = 'store'): array
    {
        if (!in_array($prefix, ['store', 'brand'], true)) throw new \InvalidArgumentException('Invalid logo prefix');
        $input = $request->validate([
            'logo_file' => 'nullable|file|image|mimes:jpeg,png,webp|max:2048|dimensions:max_width=4096,max_height=4096',
            'logo' => $admin ? 'nullable|url:https|max:2000' : 'prohibited',
            'remove_logo' => 'sometimes|boolean',
        ]);
        $file = $request->file('logo_file');
        $remove = $request->boolean('remove_logo');
        if ((int)!!$file + (int)$remove + (int)!empty($input['logo']) > 1) {
            throw ValidationException::withMessages(['logo_file' => 'Choose one logo source.']);
        }
        $directory = config('catalog.logo_directory', public_path('uploads'));
        $path = null;
        $change = [];
        if ($remove || ($admin && array_key_exists('logo', $input))) {
            $change['logo'] = $remove ? null : $input['logo'];
        }
        try {
            if ($file) {
                $name = $prefix.'-'.Str::uuid().'.'.$file->extension();
                $path = $directory.'/'.$name;
                $file->move($directory, $name);
                File::chmod($path, 0644);
                $change['logo'] = '/uploads/'.$name;
            }
            return DB::transaction(function () use ($persist, $change, $directory, $prefix) {
                [$result, $old] = $persist($change);
                if (array_key_exists('logo', $change) && $old !== $change['logo']
                    && preg_match('~^/uploads/'.$prefix.'-[a-f0-9-]{36}\.(jpg|jpeg|png|webp)$~D', $old ?? '')) {
                    DB::afterCommit(fn () => File::delete($directory.'/'.basename($old)));
                }
                return $result;
            });
        } catch (\Throwable $e) {
            if ($path) File::delete($path);
            throw $e;
        }
    }
}

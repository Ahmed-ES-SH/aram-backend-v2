<?php

namespace App\Services\Media;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Intervention\Image\Facades\Image;

class ImageService
{
    /**
     * رفع وتحديث صورة المستخدم
     *
     * @param  $user
     * @return void
     */
    public function ImageUploaderwithvariable(Request $request, $model, string $storagePath = 'images/users', $variable = 'image')
    {
        if ($request->hasFile($variable)) {
            $imageFile = $request->file($variable);

            // Generate unique filename
            $originalName = \App\Support\Helpers\UploadExtension::safeBaseName($imageFile);
            $extension = \App\Support\Helpers\UploadExtension::for($imageFile);
            $filename = $originalName.'_'.uniqid().'.'.$extension;

            // Move the file to public path
            $imageFile->move(public_path($storagePath), $filename);
            $fullImagePath = url('/').'/'.$storagePath.'/'.$filename;

            // Handle based on type: model or relation
            if ($model instanceof \Illuminate\Database\Eloquent\Relations\HasMany) {
                // Add new image record in related table
                $model->create(['image' => $fullImagePath]);
            } else {
                // Handle single image column
                $columnName = $variable;

                // Delete old image if exists
                $old_image = $model->{$columnName};
                if ($old_image) {
                    $old_image_name = basename(parse_url($old_image, PHP_URL_PATH));
                    $file_path = public_path($storagePath.'/'.$old_image_name);
                    if (File::exists($file_path)) {
                        File::delete($file_path);
                    }
                }

                // Update image column
                $model->{$columnName} = $fullImagePath;
                $model->save();
            }
        } else {
            return 'file not found';
        }
    }

    public function deleteOldImage($model, $storagePath)
    {
        if ($model) {
            $old_image = $model->image;
            $old_icon = $model->logo;

            if ($old_icon) {
                $oldIconName = basename(parse_url($old_icon, PHP_URL_PATH));
                $filePath = public_path($storagePath.'/'.$oldIconName);
                if (File::exists($filePath)) {
                    File::delete($filePath);
                }
            }
            if ($old_image) {
                // استخراج اسم الصورة من الرابط
                $oldImageName = basename(parse_url($old_image, PHP_URL_PATH));
                // تحديد المسار الفعلي للصورة في الخادم
                $filePath = public_path($storagePath.'/'.$oldImageName);

                // التحقق إذا كانت الصورة موجودة ثم حذفها
                if (File::exists($filePath)) {
                    File::delete($filePath);
                }
            }
        }
    }

    /**
     * Deletes images by their saved URLs. A URL with no file in the folder, such as an external one, is skipped.
     *
     * @param  iterable<string|null>  $urls
     */
    public function deleteStored(iterable $urls, string $storagePath): void
    {
        foreach ($urls as $url) {
            $fileName = basename((string) parse_url((string) $url, PHP_URL_PATH));

            if ($fileName !== '') {
                File::delete(public_path($storagePath.'/'.$fileName));
            }
        }
    }

    /**
     * Once the open transaction commits, deletes the files that no row's column names any more.
     * Compares file names, not whole URLs, because a client may send the same file back under
     * another host or as a path. Without an open transaction it deletes at once.
     *
     * @param  iterable<string|null>  $urls
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $model
     */
    public function deleteUnreferenced(iterable $urls, string $storagePath, string $model, string $column): void
    {
        DB::afterCommit(function () use ($urls, $storagePath, $model, $column) {
            $unreferenced = collect($urls)->filter()->reject(function (string $url) use ($model, $column) {
                $fileName = addcslashes(basename((string) parse_url($url, PHP_URL_PATH)), '\\%_');

                return $model::where($column, 'like', '%'.$fileName)->exists();
            });

            $this->deleteStored($unreferenced, $storagePath);
        });
    }

    public function uploadChatAttachment(UploadedFile $file, $model, string $storagePath = 'attachments/messages', string $variable = 'attachment'): ?string
    {
        // حذف المرفق القديم إن وجد
        $old_file = $model->{$variable};
        if ($old_file) {
            $old_file_name = basename(parse_url($old_file, PHP_URL_PATH));
            $file_path = public_path($storagePath.'/'.$old_file_name);
            if (File::exists($file_path)) {
                File::delete($file_path);
            }
        }

        // اسم جديد للملف
        $originalName = \App\Support\Helpers\UploadExtension::safeBaseName($file);
        $extension = \App\Support\Helpers\UploadExtension::for($file);
        $filename = $originalName.'_'.uniqid().'.'.$extension;

        // حفظ الملف
        $file->move(public_path($storagePath), $filename);

        // حفظ الرابط في قاعدة البيانات
        $model->{$variable} = url('/').'/'.$storagePath.'/'.$filename;
        $model->save();

        return $model->{$variable};
    }

    public function deleteChatAttachment($model, string $variable = 'attachment'): bool
    {
        if ($model->{$variable}) {
            // -------------------------
            // استخراج اسم الملف من الرابط المخزن
            // -------------------------
            $fileName = basename(parse_url($model->{$variable}, PHP_URL_PATH));
            $filePath = public_path('attachments/messages/'.$fileName); // تحديث المسار حسب الحاجة

            // -------------------------
            // حذف الملف من التخزين
            // -------------------------
            if (File::exists($filePath)) {
                File::delete($filePath);
            }

            // -------------------------
            // إزالة الرابط من قاعدة البيانات
            // -------------------------
            $model->{$variable} = null;
            $model->save();

            return true; // تم الحذف بنجاح
        }

        return false; // لا يوجد مرفق للحذف
    }
}

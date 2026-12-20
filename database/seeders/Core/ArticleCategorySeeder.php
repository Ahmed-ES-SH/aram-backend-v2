<?php

namespace Database\Seeders\Core;

use Database\Seeders\Concerns\PicksSeedImage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ArticleCategorySeeder extends Seeder
{
    use PicksSeedImage;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
        DB::table('article_categories')->truncate();
        $urlimage = config('app.backend_url');
        $path = 'images/articleCategories';
        $fullpath = public_path($path);
        $images = scandir($fullpath);
        $imagesarray = array_filter($images, function ($image) {
            return in_array(pathinfo($image, PATHINFO_EXTENSION), ['jpg', 'jpeg', 'png', 'gif', 'webp']);
        });

        $categories = [
            [
                'title_ar' => 'التقنية',
                'title_en' => 'Technology',
                'icon_name' => 'FaLaptopCode',
            ],
            [
                'title_ar' => 'الصحة',
                'title_en' => 'Health',
                'icon_name' => 'FaHeartbeat',
            ],
            [
                'title_ar' => 'العلوم',
                'title_en' => 'Science',
                'icon_name' => 'FaFlask',
            ],
            [
                'title_ar' => 'الاقتصاد',
                'title_en' => 'Economics',
                'icon_name' => 'FaChartLine',
            ],
            [
                'title_ar' => 'البيئة',
                'title_en' => 'Environment',
                'icon_name' => 'FaLeaf',
            ],
            [
                'title_ar' => 'التعليم',
                'title_en' => 'Education',
                'icon_name' => 'FaGraduationCap',
            ],
            [
                'title_ar' => 'الرياضة',
                'title_en' => 'Sports',
                'icon_name' => 'FaFutbol',
            ],
            [
                'title_ar' => 'الثقافة',
                'title_en' => 'Culture',
                'icon_name' => 'FaTheaterMasks',
            ],
            [
                'title_ar' => 'السفر',
                'title_en' => 'Travel',
                'icon_name' => 'FaPlane',
            ],
            [
                'title_ar' => 'الطعام',
                'title_en' => 'Food',
                'icon_name' => 'FaUtensils',
            ],
            [
                'title_ar' => 'الأعمال',
                'title_en' => 'Business',
                'icon_name' => 'FaBriefcase',
            ],
            [
                'title_ar' => 'الفن',
                'title_en' => 'Art',
                'icon_name' => 'FaPalette',
            ],
            [
                'title_ar' => 'التاريخ',
                'title_en' => 'History',
                'icon_name' => 'FaHistory',
            ],
            [
                'title_ar' => 'المالية',
                'title_en' => 'Finance',
                'icon_name' => 'FaCoins',
            ],
            [
                'title_ar' => 'الأزياء',
                'title_en' => 'Fashion',
                'icon_name' => 'FaTshirt',
            ],
            [
                'title_ar' => 'التسويق',
                'title_en' => 'Marketing',
                'icon_name' => 'FaBullhorn',
            ],
            [
                'title_ar' => 'التكنولوجيا الحديثة',
                'title_en' => 'Modern Technology',
                'icon_name' => 'FaMicrochip',
            ],
            [
                'title_ar' => 'الإعلام',
                'title_en' => 'Media',
                'icon_name' => 'FaNewspaper',
            ],
            [
                'title_ar' => 'التحليل السياسي',
                'title_en' => 'Political Analysis',
                'icon_name' => 'FaLandmark',
            ],
        ];
        foreach ($categories as $cat) {
            $imageuser = $this->randomImageName($imagesarray);
            // $imageurl = $urlimage . '/' . 'public/'  . $path . '/' . $imageuser;
            $imageurl = $urlimage.'/'.$path.'/'.$imageuser;
            DB::table('article_categories')->insert([
                'title_ar' => $cat['title_ar'], // توليد عنوان عشوائي
                'title_en' => $cat['title_en'], // توليد عنوان عشوائي
                'image' => $imageurl, // الصورة المولدة
                'bg_color' => '#F3F4F6',
                'icon_name' => $cat['icon_name'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
    }
}

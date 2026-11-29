<?php
declare(strict_types=1);

namespace VazinCMS;

final class BlockPatternRegistry
{
    /**
     * Pre-designed multi-block section patterns (like Gutenberg Block Patterns / Elementor Kits).
     *
     * @return array<string,array{label:string,category:string,blocks:list<array<string,mixed>>}>
     */
    public static function all(): array
    {
        return [
            'saas-landing' => [
                'label' => 'لندینگ کامل محصول و استارتاپ',
                'category' => 'landing',
                'blocks' => [
                    ['type' => 'hero', 'data' => ['badge' => 'نسخه جدید', 'title' => 'راهکار جامع رشد کسب‌وکار دیجیتال شما', 'subtitle' => 'سریع، ماژولار و مقیاس‌پذیر بدون پیچیدگی‌های فنی', 'cta_label' => 'شروع رایگان', 'cta_url' => '/fa/page/contact']],
                    ['type' => 'stats', 'data' => ['items' => [['value' => '+۹۹.۹٪', 'label' => 'آپتایم تضمین‌شده'], ['value' => '< ۵ms', 'label' => 'پاسخ‌دهی کش لبه'], ['value' => '۲۴/۷', 'label' => 'پشتیبانی تخصصی']]]],
                    ['type' => 'features', 'data' => ['items' => [['title' => 'سرعت خیره‌کننده', 'description' => 'معماری بدون گلوگاه با کش هوشمند لبه'], ['title' => 'امنیت چندلایه', 'description' => 'ایزوله‌سازی کامل ماژول‌ها با سیستم مجوزدهی'], ['title' => 'کاملاً ماژولار', 'description' => 'فعال‌سازی دقیق امکانات مورد نیاز هر سایت']]]],
                    ['type' => 'cta', 'data' => ['title' => 'همین امروز سایت حرفه‌ای خود را راه‌اندازی کنید', 'text' => 'مشاوره رایگان با تیم فنی و انتقال خودکار محتوا', 'button' => 'درخواست مشاوره', 'url' => '/fa/page/contact']],
                ],
            ],
            'editorial-article' => [
                'label' => 'قالب استاندارد مقاله سئومحور + فهرست مطالب',
                'category' => 'editorial',
                'blocks' => [
                    ['type' => 'toc', 'data' => ['title' => 'در این مقاله می‌خوانید']],
                    ['type' => 'paragraph', 'data' => ['text' => 'مقدمه جذاب مقاله که دغدغه اصلی خواننده را بیان می‌کند و ارزش کلیدی مطالعه این راهنما را نشان می‌دهد.']],
                    ['type' => 'heading', 'data' => ['level' => 2, 'text' => '۱. بررسی مفاهیم کلیدی و پیش‌نیازها']],
                    ['type' => 'callout', 'data' => ['tone' => 'info', 'title' => 'نکته کلیدی سئو', 'text' => 'استفاده از تیترهای ساختاریافته و جدول مقایسه، نرخ ماندگاری کاربر در صفحه را تا ۴۰ درصد افزایش می‌دهد.']],
                    ['type' => 'heading', 'data' => ['level' => 2, 'text' => '۲. جدول مقایسه راهکارها']],
                    ['type' => 'table', 'data' => ['csv' => "ویژگی | وزین سی‌ام‌اس | سیستم‌های سنتی\nسرعت کش لبه | زیر ۵ میلی‌ثانیه | نیازمند افزونه جانبی\nایزوله‌سازی ماژول | بومی در هسته | فاقد سندباکس"]],
                    ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'پرسش‌های متداول']],
                    ['type' => 'faq', 'data' => ['items' => [['question' => 'آیا امکان مهاجرت از وردپرس وجود دارد؟', 'answer' => 'بله، درون‌ریز بومی WXR تمام نوشته‌ها و برگه‌ها را منتقل می‌کند.']]]],
                ],
            ],
            'pricing-faq' => [
                'label' => 'بخش تعرفه‌ها + پرسش‌های متداول',
                'category' => 'marketing',
                'blocks' => [
                    ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'پلن‌های اشتراک شفاف و منعطف']],
                    ['type' => 'pricing', 'data' => ['plans' => [
                        ['name' => 'پایه', 'price' => 'رایگان', 'featured' => false, 'features' => ['امکانات اصلی هسته', 'قالب استاندارد', 'گزارش سلامت سایت'], 'cta_label' => 'شروع کنید', 'cta_url' => '/fa/page/contact'],
                        ['name' => 'حرفه‌ای', 'price' => '۹۹۰,۰۰۰ تومان', 'featured' => true, 'features' => ['تمامی ماژول‌های پیشرفته', 'پشتیبانی اختصاصی', 'چندزبانه نامحدود'], 'cta_label' => 'انتخاب پلن حرفه‌ای', 'cta_url' => '/shop'],
                    ]]],
                    ['type' => 'faq', 'data' => ['items' => [['question' => 'آیا امکان ارتقای پلن در هر زمان هست؟', 'answer' => 'بله، بدون توقف سرویس می‌توانید پلن خود را ارتقا دهید.']]]],
                ],
            ],
            'shop-showcase' => [
                'label' => 'ویترین فروشگاه آنلاین + اعتمادسازی',
                'category' => 'commerce',
                'blocks' => [
                    ['type' => 'hero', 'data' => ['badge' => 'فروش ویژه فصل', 'title' => 'جدیدترین محصولات با ارسال سریع', 'subtitle' => 'تضمین اصالت کالا و پرداخت امن اینترنتی', 'cta_label' => 'مشاهده همه محصولات', 'cta_url' => '/shop']],
                    ['type' => 'shortcode', 'data' => ['code' => '[product_grid]']],
                    ['type' => 'testimonial', 'data' => ['quote' => 'تجربه خرید فوق‌العاده سریع و پشتیبانی عالی در تمام مراحل سفارش.', 'author' => 'مشتری تاییدشده']],
                ],
            ],
        ];
    }
}

<?php
// Privacy policy. Keep it true: update it whenever we store something new or send data to a new service (e.g. push).
require __DIR__ . '/../src/app.php';
$policy = [
    'en' => [
        ['What you give us', [
            'Account: your name, email, area, phone number, what you ticked at sign-up, and password. This phone number is seen only by you and our admins. The password is stored only as a one-way hash, so we cannot read it.',
            'Blood donor details: your name, blood group, area and last donation date are shown to everyone. Your phone number is shown only to logged-in members.',
            'Businesses, jobs and notices: once approved, what you write, including contact details, is public. A notice also shows your name.',
            'Pictures added to a job or notice: public while it is live, then seen only by you and our admins. We remove the location saved inside the photo.',
            'Business photo proof and claim notes: seen only by our admins.',
            'Corrections you suggest for a business: seen by our admins and not linked to you.',
        ]],
        ['Asking the assistant', [
            'We keep questions for 30 days and your helpful / not helpful votes for 90 days, without your name or IP address. Phone numbers and emails are removed first.',
            'AI answers are saved with the question and reused, usually for 7 days, or longer when an admin has checked them.',
            'When our own data has no answer, the question, your last few messages and matching public information go to Cloudflare, which runs the AI. Phone numbers and emails are removed from your question and messages first.',
            'Voice questions: the recording goes to Cloudflare to be turned into text. We do not keep it.',
            'Reading answers aloud may use Microsoft Azure or your device\'s own voice. The answer text is sent, not your name.',
            'Please do not type private information into the chat.',
        ]],
        ['Location, cookies and technical data', [
            'Location is used only if you allow it, to show the nearest places. We do not save it in our database.',
            'We use one cookie to keep you logged in and one to remember your language. There are no advertising or tracking cookies.',
            'Your browser or phone remembers which important notices it has shown you. We do not receive this.',
            'To stop abuse we store a scrambled code made from your IP address for about a day. The company hosting our server may keep normal access logs.',
            'Fonts are loaded from Google, so Google sees your IP address. Opening WhatsApp or Google Maps from a listing takes you to those services.',
        ]],
        ['What we do not do', [
            'We do not sell your information or show adverts.',
        ]],
        ['Deleting your information', [
            'You can delete your account at any time, on the website or in the app. Your details, donor entry, posts, and the businesses you added are removed at once.',
        ]],
    ],
    'ur' => [
        ['آپ ہمیں کیا دیتے ہیں', [
            'اکاؤنٹ: آپ کا نام، ای میل، علاقہ، فون نمبر، اکاؤنٹ بناتے وقت آپ کا انتخاب، اور پاس ورڈ۔ یہ فون نمبر صرف آپ اور ہمارے ایڈمن دیکھ سکتے ہیں۔ پاس ورڈ صرف ناقابلِ واپسی کوڈ کی صورت میں محفوظ ہوتا ہے، ہم اسے پڑھ نہیں سکتے۔',
            'خون کے عطیہ دہندہ کی تفصیلات: آپ کا نام، بلڈ گروپ، علاقہ اور آخری عطیے کی تاریخ سب کو نظر آتی ہے۔ آپ کا فون نمبر صرف لاگ ان ارکان کو نظر آتا ہے۔',
            'کاروبار، ملازمتیں اور اعلانات: منظوری کے بعد آپ کی لکھی ہوئی معلومات، رابطہ نمبر سمیت، سب کو نظر آتی ہیں۔ اعلان کے ساتھ آپ کا نام بھی نظر آتا ہے۔',
            'ملازمت یا اعلان کے ساتھ لگائی گئی تصویریں: جب تک وہ فعال رہے سب کو نظر آتی ہیں، پھر صرف آپ اور ہمارے ایڈمن دیکھ سکتے ہیں۔ تصویر میں محفوظ مقام کی معلومات ہم ہٹا دیتے ہیں۔',
            'کاروبار کی تصویری تصدیق اور دعوے کی تفصیل: صرف ہمارے ایڈمن دیکھتے ہیں۔',
            'کاروبار کے لیے آپ کی تجویز کردہ درستی: ہمارے ایڈمن دیکھتے ہیں، اور یہ آپ کے نام سے منسلک نہیں ہوتی۔',
        ]],
        ['اسسٹنٹ سے سوال پوچھنا', [
            'ہم سوالات 30 دن اور آپ کی مددگار / مددگار نہیں رائے 90 دن تک رکھتے ہیں، آپ کے نام یا آئی پی ایڈریس کے بغیر۔ فون نمبر اور ای میل پہلے ہٹا دیے جاتے ہیں۔',
            'AI کے جوابات سوال کے ساتھ محفوظ ہوتے ہیں اور دوبارہ استعمال ہوتے ہیں، عموماً 7 دن تک، یا زیادہ عرصہ اگر ایڈمن نے ان کی جانچ کی ہو۔',
            'جب ہمارے ڈیٹا میں جواب نہ ہو تو سوال، آپ کے آخری چند پیغامات اور متعلقہ عوامی معلومات Cloudflare کو بھیجی جاتی ہیں جو AI چلاتا ہے۔ آپ کے سوال اور پیغامات سے فون نمبر اور ای میل پہلے ہٹا دیے جاتے ہیں۔',
            'آواز میں سوال: ریکارڈنگ تحریر میں بدلنے کے لیے Cloudflare کو بھیجی جاتی ہے۔ ہم اسے محفوظ نہیں رکھتے۔',
            'جواب پڑھ کر سنانے کے لیے Microsoft Azure یا آپ کے آلے کی اپنی آواز استعمال ہو سکتی ہے۔ صرف جواب کا متن بھیجا جاتا ہے، آپ کا نام نہیں۔',
            'براہ کرم چیٹ میں نجی معلومات نہ لکھیں۔',
        ]],
        ['مقام، کوکیز اور تکنیکی معلومات', [
            'آپ کا مقام صرف آپ کی اجازت سے، قریب ترین جگہیں دکھانے کے لیے استعمال ہوتا ہے۔ ہم اسے اپنے ڈیٹا بیس میں محفوظ نہیں کرتے۔',
            'ہم ایک کوکی آپ کو لاگ ان رکھنے اور ایک آپ کی زبان یاد رکھنے کے لیے استعمال کرتے ہیں۔ اشتہارات یا نگرانی کی کوئی کوکی نہیں۔',
            'آپ کا براؤزر یا فون یاد رکھتا ہے کہ کون سے اہم اعلانات دکھائے جا چکے ہیں۔ یہ معلومات ہمیں نہیں ملتی۔',
            'غلط استعمال روکنے کے لیے ہم آپ کے آئی پی ایڈریس سے بنا ہوا ایک خفیہ کوڈ تقریباً ایک دن رکھتے ہیں۔ ہمارا سرور چلانے والی کمپنی معمول کے لاگز رکھ سکتی ہے۔',
            'فونٹ Google سے لوڈ ہوتے ہیں، اس لیے Google کو آپ کا آئی پی ایڈریس نظر آتا ہے۔ واٹس ایپ یا گوگل میپس کھولنے پر آپ ان سروسز پر چلے جاتے ہیں۔',
        ]],
        ['ہم کیا نہیں کرتے', [
            'ہم آپ کی معلومات فروخت نہیں کرتے اور اشتہارات نہیں دکھاتے۔',
        ]],
        ['اپنی معلومات حذف کرنا', [
            'آپ کسی بھی وقت ویب سائٹ یا ایپ سے اپنا اکاؤنٹ حذف کر سکتے ہیں۔ آپ کی تفصیلات، عطیہ دہندہ کا اندراج، پوسٹس اور آپ کے شامل کیے ہوئے کاروبار فوراً ہٹا دیے جاتے ہیں۔',
        ]],
    ],
];
layout_header(t('Privacy policy'), 'narrow');
?>
<h1><?= e(t('Privacy policy')) ?></h1>
<p class="muted"><?= e(t('Last updated {date}', ['date' => fmt_date('2026-12-26')])) ?></p>
<?php foreach ($policy[lang()] as [$heading, $items]): ?>
<h2 class="section"><?= e($heading) ?></h2>
<ul><?php foreach ($items as $i): ?><li><?= e($i) ?></li><?php endforeach; ?></ul>
<?php endforeach; ?>
<p><a href="account_delete.php"><?= e(t('Delete my account')) ?></a></p>
<?php if (CONTACT_EMAIL !== ''): ?><p><?= e(t('Questions about your data:')) ?> <a dir="ltr" href="mailto:<?= e(CONTACT_EMAIL) ?>"><?= e(CONTACT_EMAIL) ?></a></p><?php endif; ?>
<?php layout_footer();

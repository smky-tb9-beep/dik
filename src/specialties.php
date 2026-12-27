<?php
/**
 * Doctor specialties: slug => [English label, Urdu label, topic words, doctor titles]. The same words are looked for in
 * questions ("dil ka doctor") and in a listing's name and description. Titles ("dentist") mean a doctor on their own;
 * topic words ("skin") only count next to a doctor or hospital word. Order matters: surgery is last, so "eye surgeon" is
 * eye. Words must be in assistant_normalize() form. Each label must itself be understood as its specialty (tested).
 */
const SPECIALTIES = [
    'heart' => ['Heart doctor', 'دل کا ڈاکٹر', ['heart', 'cardiac', 'cardio', 'cardiology', 'dil', 'دل', 'قلب'], ['cardiologist', 'کارڈیالوجسٹ']],
    // not جلدی / jaldi alone: that is "quickly"
    'skin' => ['Skin doctor', 'جلد کا ڈاکٹر', ['skin', 'derma', 'dermatology', 'امراض جلد', 'جلدی امراض', 'جلد کا', 'جلد کے', 'جلد کی', 'اسکن'], ['dermatologist', 'ڈرماٹولوجسٹ']],
    'eye' => ['Eye doctor', 'آنکھوں کا ڈاکٹر', ['eye', 'eyes', 'ophthalmology', 'aankh', 'ankh', 'aankhon', 'ankhon', 'آنکھ', 'آنکھوں', 'چشم'], ['ophthalmologist']],
    'dental' => ['Dentist', 'دانتوں کا ڈاکٹر', ['dental', 'teeth', 'tooth', 'orthodontic', 'dant', 'daant', 'danton', 'daanton', 'دانت', 'دانتوں', 'ڈینٹل'], ['dentist', 'dentists', 'orthodontist', 'ڈینٹسٹ']],
    'women' => ["Women's doctor", 'خواتین کی ڈاکٹر', ['women', 'lady', 'gynae', 'gyne', 'gynaecology', 'gynecology', 'maternity', 'fertility', 'pregnancy', 'khawateen', 'aurton', 'خواتین', 'عورتوں', 'لیڈی', 'گائنی', 'زچہ', 'حمل'], ['gynecologist', 'gynaecologist', 'گائناکالوجسٹ']],
    'child' => ['Child doctor', 'بچوں کا ڈاکٹر', ['child', 'children', 'kids', 'baby', 'pediatric', 'paediatric', 'pediatrics', 'paediatrics', 'bacha', 'bache', 'bachay', 'bachon', 'بچہ', 'بچے', 'بچوں', 'اطفال'], ['pediatrician', 'paediatrician']],
    'bone' => ['Bone doctor', 'ہڈیوں کا ڈاکٹر', ['bone', 'bones', 'joint', 'joints', 'ortho', 'orthopedic', 'orthopaedic', 'orthopedics', 'orthopaedics', 'orthpedic', 'haddi', 'haddiyon', 'ہڈی', 'ہڈیوں', 'جوڑوں', 'آرتھوپیڈک'], ['orthopedist']],
    'ent' => ['Ear, nose and throat doctor', 'کان ناک گلے کا ڈاکٹر', ['ent', 'ear', 'nose', 'throat', 'kaan', 'naak', 'gala', 'کان', 'ناک', 'گلے', 'گلا'], []],
    'brain' => ['Brain and nerve doctor', 'دماغ اور اعصاب کا ڈاکٹر', ['brain', 'nerve', 'neuro', 'neurology', 'dimagh', 'دماغ', 'اعصاب'], ['neurologist', 'neurosurgeon', 'neurophysician']],
    'mental' => ['Mental health doctor', 'نفسیاتی ڈاکٹر', ['mental', 'psychiatry', 'depression', 'nafsiyati', 'نفسیاتی', 'نفسیات'], ['psychiatrist', 'psychologist']],
    'kidney' => ['Kidney doctor', 'گردوں کا ڈاکٹر', ['kidney', 'kidneys', 'gurda', 'gurday', 'urology', 'nephrology', 'dialysis', 'گردہ', 'گردے', 'گردوں'], ['urologist', 'nephrologist']],
    'stomach' => ['Stomach doctor', 'معدے کا ڈاکٹر', ['stomach', 'gastro', 'liver', 'maida', 'pait', 'jigar', 'معدہ', 'معدے', 'پیٹ', 'جگر'], ['gastroenterologist']],
    'diabetes' => ['Diabetes doctor', 'شوگر کا ڈاکٹر', ['diabetes', 'diabetic', 'sugar', 'شوگر', 'ذیابیطس'], ['diabetologist', 'endocrinologist']],
    'chest' => ['Chest doctor', 'سینے کا ڈاکٹر', ['chest', 'lung', 'lungs', 'saans', 'pulmonology', 'سینے', 'پھیپھڑوں', 'سانس'], ['pulmonologist']],
    'cancer' => ['Cancer doctor', 'کینسر کا ڈاکٹر', ['cancer', 'oncology', 'کینسر'], ['oncologist']],
    'physio' => ['Physiotherapist', 'فزیوتھراپسٹ', ['physio', 'physiotherapy', 'rehab', 'فزیوتھراپی'], ['physiotherapist', 'فزیوتھراپسٹ']],
    'homeo' => ['Homeopathic doctor', 'ہومیوپیتھک ڈاکٹر', ['homeo', 'homeopathic', 'homeopathy', 'ہومیوپیتھک', 'ہومیو'], ['homeopath']],
    'surgery' => ['Surgeon', 'سرجن', ['surgery', 'surgical', 'سرجری', 'آپریشن'], ['surgeon', 'سرجن']],
];

/** "skin specialist" is a doctor even without the word doctor. */
const SPECIALIST_WORDS = ['specialist', 'specialists', 'اسپیشلسٹ', 'سپیشلسٹ', 'ماہر'];

function specialty_label(string $slug): string
{
    return SPECIALTIES[$slug][lang() === 'ur' ? 1 : 0];
}

/** Pure: first specialty named in already-normalized $text, or null. */
function specialty_find(string $text): ?string
{
    foreach (SPECIALTIES as $slug => [, , $topics, $titles]) {
        if (assistant_find($text, array_merge($topics, $titles)) !== null) return $slug;
    }
    return null;
}

/** Pure: $text names a doctor by title ("cardiologist", "eye surgeon", "skin specialist") without the word doctor. */
function specialty_is_title(string $text): bool
{
    return assistant_find($text, array_merge(SPECIALIST_WORDS, ...array_column(array_values(SPECIALTIES), 3))) !== null;
}

/** Pure: $text without any word of this specialty, so only an area or a name is left. */
function specialty_strip(string $text, string $slug): string
{
    foreach (array_merge(SPECIALTIES[$slug][2], SPECIALTIES[$slug][3], SPECIALIST_WORDS, SPECIALTIES['surgery'][3]) as $w) $text = assistant_remove($text, $w);
    return $text;
}

/**
 * Ids of approved doctors and hospitals with this specialty ticked, or, when none is ticked, whose name or description
 * names it; they also match every word of $terms. A clinic filed under another category counts when its name starts with "Dr".
 * shortcut: checks every doctor and hospital in PHP; move to an indexed column if there are ever thousands.
 */
function specialty_ids(string $slug, string $terms = ''): array
{
    $rows = db()->query("SELECT id, name, area, address, description FROM businesses
        WHERE status = 'approved' AND (category IN ('doctor', 'hospital') OR name LIKE 'dr %' OR name LIKE 'dr.%')")->fetchAll();
    $words = array_merge(SPECIALTIES[$slug][2], SPECIALTIES[$slug][3]);
    $ticked = array_map(function ($d) { return $d['specialty'] ?? null; }, details_for(array_column($rows, 'id')));
    $ids = [];
    foreach ($rows as $b) {
        $about = assistant_normalize($b['name'] . ' ' . $b['description']);
        if (isset($ticked[$b['id']]) ? !in_array($slug, $ticked[$b['id']], true) : assistant_find($about, $words) === null) continue;
        $all = $about . ' ' . assistant_normalize($b['area'] . ' ' . $b['address']);
        foreach (preg_split('/\s+/u', $terms, -1, PREG_SPLIT_NO_EMPTY) as $w) {
            $hit = false;
            foreach (listing_word_variants($w) as $v) $hit = $hit || mb_strpos($all, $v) !== false;
            if (!$hit) continue 2;
        }
        $ids[] = (int)$b['id'];
    }
    return $ids;
}

/** Up to $limit general hospitals (not an eye or cancer hospital), those with a phone first: where to ask when no specialist is listed. */
function specialty_fallback_hospitals(int $limit = 3): array
{
    $rows = array_filter(listing_search(null, 'hospital', 1, 100)['items'], function ($b) {
        return specialty_find(assistant_normalize($b['name'] . ' ' . $b['description'])) === null;
    });
    usort($rows, function ($a, $b) { return empty($a['phone']) <=> empty($b['phone']); });
    return array_slice($rows, 0, $limit);
}

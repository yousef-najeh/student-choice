<?php

/*
 * NextStep's fixed lists, copied from its original js/data.js. The frontend
 * receives them through the generated /js/data.js (see CatalogController).
 *
 * The desire and skill `id`s are what majors store in their `desires` /
 * `skills` columns, and what saved assessments and test results contain, so
 * don't change an id once it's in use. `interests` is the older list the
 * desire types replaced: majors keep that column, but nothing reads it now. The skills test (skills-test.js) matches skills by
 * their Arabic label.
 */

return [
    // Where a student can live (assessment and transport calculator).
    'cities' => ['رام الله', 'القدس', 'نابلس', 'الخليل', 'بيت لحم', 'جنين', 'طولكرم', 'قلقيلية', 'سلفيت', 'طوباس', 'أريحا'],

    'interests' => [
        ['id' => 'medicine', 'label' => 'الطب والصحة'],
        ['id' => 'engineering', 'label' => 'الهندسة'],
        ['id' => 'tech', 'label' => 'التكنولوجيا والبرمجة'],
        ['id' => 'business', 'label' => 'إدارة الأعمال والاقتصاد'],
        ['id' => 'law', 'label' => 'القانون والسياسة'],
        ['id' => 'education', 'label' => 'التربية والتعليم'],
        ['id' => 'arts', 'label' => 'الفنون والإعلام'],
        ['id' => 'science', 'label' => 'العلوم والبحث'],
        ['id' => 'social', 'label' => 'العمل الاجتماعي والإنساني'],
        ['id' => 'agriculture', 'label' => 'الزراعة والبيئة'],
    ],

    /*
     * What a student wants to do, measured by the optional desires and hobbies
     * test (public/js/desires-test.js). Majors are tagged with these in their
     * `desires` column, and the test's result is a percentage per type.
     */
    'desires' => [
        ['id' => 'care', 'label' => 'رعاية الناس وصحتهم'],
        ['id' => 'teach', 'label' => 'التعليم وتوجيه الآخرين'],
        ['id' => 'build', 'label' => 'البناء والآلات والعمل اليدوي'],
        ['id' => 'digital', 'label' => 'الحاسوب والعالم الرقمي'],
        ['id' => 'discover', 'label' => 'الاكتشاف والعلوم'],
        ['id' => 'create', 'label' => 'الفن والتصميم والتعبير'],
        ['id' => 'trade', 'label' => 'التجارة والمال والمشاريع'],
        ['id' => 'justice', 'label' => 'المجتمع والقانون والشأن العام'],
        ['id' => 'words', 'label' => 'اللغات والقراءة والكتابة'],
        ['id' => 'nature', 'label' => 'الطبيعة والزراعة والحيوان'],
    ],

    'skills' => [
        ['id' => 'analysis', 'label' => 'تحليل وحل مشكلات'],
        ['id' => 'math', 'label' => 'رياضيات ومنطق'],
        ['id' => 'comm', 'label' => 'تواصل وإقناع'],
        ['id' => 'creativity', 'label' => 'إبداع وتصميم'],
        ['id' => 'leadership', 'label' => 'قيادة وتنظيم'],
        ['id' => 'languages', 'label' => 'لغات وكتابة'],
        ['id' => 'hands', 'label' => 'عمل تطبيقي وعملي'],
        ['id' => 'empathy', 'label' => 'تعاطف ورعاية الآخرين'],
    ],

    /*
     * The categories imported majors are grouped into (the majors page filter),
     * with the icon, interests, desires and skills a major in that category
     * gets, so it takes part in the guidance test. NextStep's own majors keep
     * their hand-written values from database/nextstep-seed.json instead.
     */
    'import_fields' => [
        'الصحة' => ['icon' => '🩺', 'interests' => ['medicine'], 'desires' => ['care'], 'skills' => ['empathy', 'analysis']],
        'البيطرة' => ['icon' => '🐾', 'interests' => ['agriculture', 'medicine'], 'desires' => ['nature', 'care'], 'skills' => ['empathy', 'hands']],
        'الهندسة' => ['icon' => '⚙️', 'interests' => ['engineering'], 'desires' => ['build'], 'skills' => ['math', 'hands', 'analysis']],
        'العمارة والبناء' => ['icon' => '🏗️', 'interests' => ['engineering', 'arts'], 'desires' => ['build', 'create'], 'skills' => ['creativity', 'math', 'hands']],
        'تكنولوجيا المعلومات' => ['icon' => '💻', 'interests' => ['tech'], 'desires' => ['digital'], 'skills' => ['analysis', 'math', 'creativity']],
        'الأعمال والإدارة' => ['icon' => '📊', 'interests' => ['business'], 'desires' => ['trade'], 'skills' => ['leadership', 'comm', 'math']],
        'التعليم' => ['icon' => '📚', 'interests' => ['education'], 'desires' => ['teach'], 'skills' => ['comm', 'empathy', 'leadership']],
        'الفنون والتصميم' => ['icon' => '🎨', 'interests' => ['arts'], 'desires' => ['create'], 'skills' => ['creativity', 'hands']],
        'الإعلام' => ['icon' => '📰', 'interests' => ['arts'], 'desires' => ['words', 'create'], 'skills' => ['comm', 'languages', 'creativity']],
        'اللغات' => ['icon' => '🗣️', 'interests' => ['education', 'arts'], 'desires' => ['words'], 'skills' => ['languages', 'comm']],
        'القانون' => ['icon' => '⚖️', 'interests' => ['law'], 'desires' => ['justice'], 'skills' => ['comm', 'analysis', 'languages']],
        'العلوم الاجتماعية والنفسية' => ['icon' => '🧠', 'interests' => ['social'], 'desires' => ['justice', 'care'], 'skills' => ['empathy', 'comm', 'analysis']],
        'الدراسات الإسلامية والإنسانية' => ['icon' => '📖', 'interests' => ['social', 'education'], 'desires' => ['words', 'justice'], 'skills' => ['languages', 'comm']],
        'خدمات الأمن' => ['icon' => '🛡️', 'interests' => ['law', 'social'], 'desires' => ['justice'], 'skills' => ['leadership', 'hands']],
        'السياحة والضيافة والخدمات' => ['icon' => '🤝', 'interests' => ['social', 'business'], 'desires' => ['care', 'trade'], 'skills' => ['comm', 'empathy', 'hands']],
        'الزراعة والبيئة' => ['icon' => '🌱', 'interests' => ['agriculture'], 'desires' => ['nature'], 'skills' => ['hands', 'analysis']],
        'التصنيع' => ['icon' => '🏭', 'interests' => ['engineering'], 'desires' => ['build'], 'skills' => ['hands', 'analysis']],
        'الرياضيات والإحصاء' => ['icon' => '📐', 'interests' => ['science'], 'desires' => ['discover'], 'skills' => ['math', 'analysis']],
        'العلوم الحياتية' => ['icon' => '🧬', 'interests' => ['science', 'medicine'], 'desires' => ['discover', 'nature'], 'skills' => ['analysis', 'math']],
        'العلوم الطبيعية' => ['icon' => '🔬', 'interests' => ['science'], 'desires' => ['discover'], 'skills' => ['math', 'analysis']],
    ],

    /*
     * How the spreadsheet's free-text study field (column H, e.g. "التمريض
     * والعلوم الطبية") picks one of the categories above. The rules are tried
     * in order and the first one with a matching word wins, so a field naming
     * two areas lands in the earlier one. A keyword matches the start of a
     * word ("هندس" matches "الهندسة"); one ending in "$" must be the whole
     * word ("طب$" matches "الطب" but not "الطبيعية"). Arabic is compared
     * loosely: أ/إ/آ = ا, ة = ه, ى = ي, and a leading "ال"/"وال" is ignored.
     * A field matching nothing goes to "أخرى".
     */
    'import_categories' => [
        ['البيطرة', ['بيطر']],
        ['التعليم', ['تعليم', 'تربيه', 'تربوي', 'طفل', 'طفوله', 'معلم']],
        ['الإعلام', ['اعلام', 'صحاف', 'علاقات']],
        ['العمارة والبناء', ['معمار', 'عماره', 'بناء', 'انشاء', 'مساحه', 'جيوماتكس', 'ديكور', 'مدني']],
        ['تكنولوجيا المعلومات', ['معلومات', 'حاسوب', 'حوسبه', 'برمج', 'شبكات', 'ذكاء', 'اتصالات']],
        ['الهندسة', ['هندس', 'ميكانيك', 'كهرب', 'الكترون', 'تحكم', 'طاقه', 'تبريد', 'تكييف', 'سيار', 'صيانه']],
        ['الزراعة والبيئة', ['زراع', 'بيئ', 'اغذيه', 'تغذيه']],
        ['العلوم الاجتماعية والنفسية', ['اجتماع', 'نفس', 'سياس', 'رفاه', 'تنميه']],
        ['الصحة', ['صحه', 'صحي', 'طب$', 'طبي$', 'طبيه$', 'تمريض', 'قباله', 'صيدل', 'تحاليل', 'علاج', 'تاهيل', 'اسنان', 'اسعاف']],
        ['الدراسات الإسلامية والإنسانية', ['اسلام', 'شريع', 'شرعي', 'دين', 'لاهوت', 'كنس', 'كنيس', 'كتابيه', 'روحي', 'فلسف', 'تاريخ', 'جغراف', 'اثار', 'انسان']],
        ['القانون', ['قانون', 'حقوق', 'قضاء']],
        ['خدمات الأمن', ['امن', 'شرطه', 'عسكر']],
        ['السياحة والضيافة والخدمات', ['سياح', 'فندق', 'ضياف', 'طهي', 'اطعام', 'حلويات', 'مخبوزات', 'تجميل', 'شعر', 'رياضه', 'رياضيه', 'ايواء', 'شخصيه']],
        ['الأعمال والإدارة', ['اعمال', 'ادار', 'محاسب', 'مالي', 'تسويق', 'تمويل', 'مصارف', 'مصرف', 'تامين', 'سكرتار', 'تجار', 'رياده', 'اقتصاد', 'متاجر']],
        ['الفنون والتصميم', ['فن$', 'فنون', 'فني$', 'فنيه$', 'تصميم', 'موسيق', 'مسرح', 'سينما', 'سينمائ', 'ازياء', 'حرف', 'تصوير', 'وسائط', 'دراما', 'رسم']],
        ['اللغات', ['لغ', 'اداب', 'ترجم']],
        ['التصنيع', ['تصنيع', 'صناع', 'معالجه']],
        ['الرياضيات والإحصاء', ['رياضيات', 'احصاء']],
        ['العلوم الحياتية', ['حيوي', 'احياء', 'بيولوج']],
        ['العلوم الطبيعية', ['فيزي', 'كيمي', 'علوم']],
        ['تكنولوجيا المعلومات', ['تكنولوج', 'تقني']],
    ],

    // The city of an institution whose spreadsheet rows leave the city column
    // empty and whose name doesn't say it, by a part of its name.
    'import_institution_cities' => [
        'جامعة الزيتونة' => 'سلفيت',
        'جامعة الاستقلال' => 'أريحا',
    ],

    // Shekels per Jordanian dinar, roughly. Only used to put a price given in
    // shekels into the same low / medium / high cost level as one in dinars.
    'ils_per_jod' => 5,

    /*
     * Transport estimate, one-way fares in shekels. A village's fare to its
     * city is its distance level's price here, unless the admin gave it a
     * custom price. `in_city_fare` is the ride inside a city to a college in
     * that same city. Fares between cities are in the `city_routes` table.
     */
    'transport' => [
        'village_prices' => ['close' => 5, 'medium' => 7, 'far' => 10],
        'in_city_fare' => 5,
    ],

    // Credit-hour price in dinars up to which an imported major counts as low / medium cost; above is high.
    'import_cost_levels' => ['low' => 25, 'medium' => 50],
];

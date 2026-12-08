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
     * Used by bin/import-majors.php for majors from the Excel catalog, which has
     * no icons/desires/skills: they're filled from the major's study field
     * (column H), so imported majors take part in the guidance test. Admins can
     * change any of them afterwards; the import never overwrites a value.
     */
    'import_fields' => [
        'الهندسة والحرف الهندسية' => ['icon' => '⚙️', 'interests' => ['engineering'], 'desires' => ['build'], 'skills' => ['math', 'hands', 'analysis']],
        'الأعمال والإدارة' => ['icon' => '📊', 'interests' => ['business'], 'desires' => ['trade'], 'skills' => ['leadership', 'comm', 'math']],
        'الفنون' => ['icon' => '🎨', 'interests' => ['arts'], 'desires' => ['create'], 'skills' => ['creativity', 'hands']],
        'تكنولوجيا الاتصالات والمعلومات' => ['icon' => '💻', 'interests' => ['tech'], 'desires' => ['digital'], 'skills' => ['analysis', 'math', 'creativity']],
        'التعليم' => ['icon' => '📚', 'interests' => ['education'], 'desires' => ['teach'], 'skills' => ['comm', 'empathy', 'leadership']],
        'الهندسة المعمارية والبناء' => ['icon' => '🏗️', 'interests' => ['engineering', 'arts'], 'desires' => ['build', 'create'], 'skills' => ['creativity', 'math', 'hands']],
        'الزراعة' => ['icon' => '🌱', 'interests' => ['agriculture'], 'desires' => ['nature'], 'skills' => ['hands', 'analysis']],
        'التصنيع والمعالجة' => ['icon' => '🏭', 'interests' => ['engineering'], 'desires' => ['build'], 'skills' => ['hands', 'analysis']],
        'العلوم البيولوجية والعلوم المتصلة بها' => ['icon' => '🧬', 'interests' => ['science', 'medicine'], 'desires' => ['discover', 'nature'], 'skills' => ['analysis', 'math']],
        'الصحة' => ['icon' => '🩺', 'interests' => ['medicine'], 'desires' => ['care'], 'skills' => ['empathy', 'analysis']],
        'البيطرة' => ['icon' => '🐾', 'interests' => ['agriculture', 'medicine'], 'desires' => ['nature', 'care'], 'skills' => ['empathy', 'hands']],
        'العلوم الفيزيائية' => ['icon' => '🔬', 'interests' => ['science'], 'desires' => ['discover'], 'skills' => ['math', 'analysis']],
        'اللغات' => ['icon' => '🗣️', 'interests' => ['education', 'arts'], 'desires' => ['words'], 'skills' => ['languages', 'comm']],
        'الصحافة والإعلام' => ['icon' => '📰', 'interests' => ['arts'], 'desires' => ['words', 'create'], 'skills' => ['comm', 'languages', 'creativity']],
        'الخدمات الشخصية' => ['icon' => '🤝', 'interests' => ['social'], 'desires' => ['care'], 'skills' => ['comm', 'empathy']],
        'الرياضيات والإحصاء' => ['icon' => '📐', 'interests' => ['science'], 'desires' => ['discover'], 'skills' => ['math', 'analysis']],
    ],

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

    // Credit-hour price (JOD) up to which an imported major counts as low / medium cost; above is high.
    'import_cost_levels' => ['low' => 25, 'medium' => 50],
];

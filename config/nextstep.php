<?php

/*
 * NextStep's fixed lists, copied from its original js/data.js. The frontend
 * receives them through the generated /js/data.js (see CatalogController).
 *
 * The interest and skill `id`s are what majors store in their `interests` /
 * `skills` columns, and what saved assessments contain, so don't change an
 * id once it's in use. The skills test (skills-test.js) matches skills by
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
     * no icons/interests/skills: they're filled from the major's study field
     * (column H), so imported majors take part in the guidance test. Admins can
     * change any of them afterwards; the import never overwrites a value.
     */
    'import_fields' => [
        'الهندسة والحرف الهندسية' => ['icon' => '⚙️', 'interests' => ['engineering'], 'skills' => ['math', 'hands', 'analysis']],
        'الأعمال والإدارة' => ['icon' => '📊', 'interests' => ['business'], 'skills' => ['leadership', 'comm', 'math']],
        'الفنون' => ['icon' => '🎨', 'interests' => ['arts'], 'skills' => ['creativity', 'hands']],
        'تكنولوجيا الاتصالات والمعلومات' => ['icon' => '💻', 'interests' => ['tech'], 'skills' => ['analysis', 'math', 'creativity']],
        'التعليم' => ['icon' => '📚', 'interests' => ['education'], 'skills' => ['comm', 'empathy', 'leadership']],
        'الهندسة المعمارية والبناء' => ['icon' => '🏗️', 'interests' => ['engineering', 'arts'], 'skills' => ['creativity', 'math', 'hands']],
        'الزراعة' => ['icon' => '🌱', 'interests' => ['agriculture'], 'skills' => ['hands', 'analysis']],
        'التصنيع والمعالجة' => ['icon' => '🏭', 'interests' => ['engineering'], 'skills' => ['hands', 'analysis']],
        'العلوم البيولوجية والعلوم المتصلة بها' => ['icon' => '🧬', 'interests' => ['science', 'medicine'], 'skills' => ['analysis', 'math']],
        'الصحة' => ['icon' => '🩺', 'interests' => ['medicine'], 'skills' => ['empathy', 'analysis']],
        'البيطرة' => ['icon' => '🐾', 'interests' => ['agriculture', 'medicine'], 'skills' => ['empathy', 'hands']],
        'العلوم الفيزيائية' => ['icon' => '🔬', 'interests' => ['science'], 'skills' => ['math', 'analysis']],
        'اللغات' => ['icon' => '🗣️', 'interests' => ['education', 'arts'], 'skills' => ['languages', 'comm']],
        'الصحافة والإعلام' => ['icon' => '📰', 'interests' => ['arts'], 'skills' => ['comm', 'languages', 'creativity']],
        'الخدمات الشخصية' => ['icon' => '🤝', 'interests' => ['social'], 'skills' => ['comm', 'empathy']],
        'الرياضيات والإحصاء' => ['icon' => '📐', 'interests' => ['science'], 'skills' => ['math', 'analysis']],
    ],

    // Credit-hour price (JOD) up to which an imported major counts as low / medium cost; above is high.
    'import_cost_levels' => ['low' => 25, 'medium' => 50],
];

<?php
/**
 * Generated at /js/data.js by CatalogController::dataJs. The constants have
 * the same names and shapes as NextStep's original hand-written data.js,
 * filled from the database; the helper functions below are NextStep's own,
 * unchanged.
 *
 * @var array $cities $streams $interests $skills $universities $majors
 */
$js = fn (mixed $value): string => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
?>
// Generated from the database. Edit the catalog in the admin panel, not here.

const CITIES = <?= $js($cities) ?>;

const STREAMS = <?= $js($streams) ?>;

const INTERESTS = <?= $js($interests) ?>;

const SKILLS = <?= $js($skills) ?>;

const UNIVERSITIES = <?= $js($universities) ?>;

const MAJORS = <?= $js($majors) ?>;

const COST_LABELS = {
  low: "تكلفة منخفضة نسبياً",
  medium: "تكلفة متوسطة",
  high: "تكلفة مرتفعة",
};

function getUniversity(id) {
  return UNIVERSITIES.find((u) => u.id === id);
}

function getStreamLabel(id) {
  const s = STREAMS.find((x) => x.id === id);
  return s ? s.label : id;
}

/*
  أسعار المواصلات بالشيكل.
  هذه قيم تجريبية للتوضيح فقط، وليست أسعارًا فعلية.
  عدّليها بعد جمع الأسعار من مصادر موثوقة.
*/

const TRANSPORT_COSTS = {
  "طولكرم": {
    "نابلس": 10,
    "رام الله": 20,
    "الخليل": 35
  },
  "نابلس": {
    "طولكرم": 10,
    "رام الله": 15,
    "الخليل": 30
  },
  "رام الله": {
    "طولكرم": 20,
    "نابلس": 15,
    "الخليل": 25
  },
  "الخليل": {
    "طولكرم": 35,
    "نابلس": 30,
    "رام الله": 25
  }
};

function getTransportCost(homeCity, universityCity) {
  if (homeCity === universityCity) return 0;

  return TRANSPORT_COSTS[homeCity]?.[universityCity] ?? null;
}


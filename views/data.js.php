<?php
/**
 * Generated at /js/data.js by CatalogController::dataJs. The constants have
 * the same names and shapes as NextStep's original hand-written data.js,
 * filled from the database; getUniversity() and getStreamLabel() are
 * NextStep's own, unchanged. The transport constants and getTransportCost()
 * replace NextStep's placeholder TRANSPORT_COSTS table.
 *
 * @var array $cities $streams $desires $skills $universities $majors $villages
 * @var object $cityRoutes
 * @var int|float $inCityFare
 */
$js = fn (mixed $value): string => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
?>
// Generated from the database. Edit the catalog in the admin panel, not here.

const CITIES = <?= $js($cities) ?>;

const STREAMS = <?= $js($streams) ?>;

// أنواع الميول: ما يرغب الطالب في عمله. يقيسها اختبار الميول والهوايات، والتخصصات موسومة بها.
const DESIRES = <?= $js($desires) ?>;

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
  المواصلات: الأسعار باتجاه واحد بالشيكل، وتُدار من لوحة الإدارة.
  VILLAGES     [{name, city, price}]  price = أجرة القرية إلى مدينتها
  CITY_ROUTES  {"مدينة|مدينة": price}  نفس السعر في الاتجاهين
  IN_CITY_FARE أجرة التنقل داخل المدينة إلى جامعة في المدينة نفسها
*/

const VILLAGES = <?= $js($villages) ?>;

const CITY_ROUTES = <?= $js($cityRoutes) ?>;

const IN_CITY_FARE = <?= $js($inCityFare) ?>;

function getVillages(city) {
  return VILLAGES.filter((v) => v.city === city);
}

/*
  تكلفة الذهاب فقط من السكن إلى الجامعة:
    داخل المدينة ← جامعة في المدينة نفسها:  IN_CITY_FARE
    داخل المدينة ← مدينة أخرى:              سعر المسار بين المدينتين
    قرية ← جامعة في مدينتها:                سعر القرية + IN_CITY_FARE
    قرية ← مدينة أخرى:                      سعر القرية + سعر المسار بين المدينتين
  villageName فارغ = يسكن في المدينة نفسها.
  تعيد {village, inCity, cityRoute, total} أو null إذا لم يتوفر سعر.
*/
function getTransportCost(homeCity, villageName, universityCity) {
  if (!homeCity || !universityCity) return null;

  let village = 0;
  if (villageName) {
    const v = VILLAGES.find((x) => x.city === homeCity && x.name === villageName);
    if (!v) return null;
    village = v.price;
  }

  let inCity = 0;
  let cityRoute = 0;
  if (homeCity === universityCity) {
    inCity = IN_CITY_FARE;
  } else {
    const price = CITY_ROUTES[homeCity + "|" + universityCity] ?? CITY_ROUTES[universityCity + "|" + homeCity];
    if (price === undefined) return null;
    cityRoute = price;
  }

  return { village, inCity, cityRoute, total: village + inCity + cityRoute };
}

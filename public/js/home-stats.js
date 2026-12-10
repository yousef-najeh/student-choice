/*
 * الصفحة الرئيسية: عدد التخصصات والجامعات والكليات من قاعدة البيانات (GET /api/stats)،
 * فيبقى الرقم صحيحًا بعد كل استيراد أو تعديل. إذا تعذّر الطلب يبقى الرقم المكتوب في index.html.
 *
 * يعتمد على api.js (Api).
 */
(function () {
  "use strict";

  const majors = document.getElementById("statMajors");
  const universities = document.getElementById("statUniversities");
  if (!majors || !universities) return;

  Api.get("/stats")
    .then(function (stats) {
      if (stats.majors) majors.textContent = stats.majors;
      if (stats.universities) universities.textContent = stats.universities;
    })
    .catch(function () {});
})();

/*
 * الصفحة الرئيسية: آراء الطلاب الحقيقية في قسم التجارب. الخادم (GET /api/feedback)
 * يرسل الآراء ذات 4 و5 نجوم فقط، الأعلى تقييمًا ثم الأحدث، باسم الطالب الأول فقط.
 * إذا لم يوجد أي رأي بعد، تبقى الأمثلة التوضيحية المكتوبة في index.html كما هي.
 *
 * يعتمد على api.js (Api, esc).
 */
(function () {
  "use strict";

  const grid = document.getElementById("feedbackGrid");
  if (!grid) return;

  function stars(rating) {
    return "★".repeat(rating) + "☆".repeat(5 - rating);
  }

  function monthYear(iso) {
    const date = new Date(iso);
    return isNaN(date) ? "" : date.toLocaleDateString("ar-u-nu-latn", { month: "long", year: "numeric" });
  }

  Api.get("/feedback")
    .then(function (items) {
      if (!Array.isArray(items) || !items.length) return;

      document.getElementById("feedbackTitle").textContent = "آراء طلابنا";
      document.getElementById("feedbackSubtitle").textContent = "تقييمات حقيقية من طلاب استخدموا Next Step.";

      grid.innerHTML = items
        .map(function (f) {
          return (
            '<div class="card testimonial-card">' +
            '<span class="testimonial-stars" role="img" aria-label="التقييم ' + f.rating + ' من 5">' + stars(f.rating) + "</span>" +
            '<p class="testimonial-text">«' + esc(f.message) + "»</p>" +
            '<div class="testimonial-author-row">' +
            '<div class="author-avatar">' + esc(f.name.charAt(0)) + "</div>" +
            '<div class="author-info">' +
            '<h4 class="author-name">' + esc(f.name) + "</h4>" +
            '<span class="author-details">' + esc(monthYear(f.date)) + "</span>" +
            "</div></div></div>"
          );
        })
        .join("");
    })
    .catch(function () {
      // الأمثلة التوضيحية تبقى ظاهرة إذا تعذّر التحميل.
    });
})();

/*
 * ملفي: بيانات الطالب ومنحه، ونتيجتا الاختبارين الاختياريين المحفوظتان في حسابه
 * (الميول والهوايات، والمهارات) مع رابط لإجراء كل اختبار أو إعادته.
 * يعتمد على api.js (requireLogin, Api, esc) وapp.js (syncTestResultsWithAccount, renderDesireBars, renderSkillBars)
 * وdata.js (SKILLS).
 */
(function () {
  "use strict";

  if (!requireLogin()) return;

  // المشرف ليس له ملف طالب.
  const sessionUser = Api.getUser();
  if (sessionUser && sessionUser.role === "admin") {
    window.location.href = "admin.html";
    return;
  }

  const $ = function (id) {
    return document.getElementById(id);
  };

  function renderDesires(desires) {
    $("desiresBadge").classList.toggle("hidden", !desires);
    $("desiresEmpty").classList.toggle("hidden", Boolean(desires));
    $("desiresLink").textContent = desires ? "إعادة الاختبار" : "ابدأ الاختبار";
    $("desiresLink").className = desires ? "btn btn-ghost" : "btn btn-primary";

    if (desires) renderDesireBars($("desiresBars"), desires);
    else $("desiresBars").replaceChildren();
  }

  // top = رموز أعلى ثلاث مهارات، percents = نسبة كل مهارة (null لنتيجة قديمة حُفظت بلا نِسَب).
  function renderSkills(top, percents) {
    const done = (top || []).length > 0;

    $("skillsBadge").classList.toggle("hidden", !done);
    $("skillsEmpty").classList.toggle("hidden", done);
    $("skillsLink").textContent = done ? "إعادة الاختبار" : "ابدأ الاختبار";
    $("skillsLink").className = done ? "btn btn-ghost" : "btn btn-primary";

    const box = $("skillsBars");
    if (!done) {
      box.replaceChildren();
    } else if (percents) {
      renderSkillBars(box, { top: top, percents: percents });
    } else {
      box.innerHTML =
        '<div class="chip-row">' +
        top
          .map(function (id) {
            const skill = SKILLS.find(function (s) {
              return s.id === id;
            });
            return skill ? '<span class="chip">' + esc(skill.label) + "</span>" : "";
          })
          .join("") +
        "</div>";
    }
  }

  syncTestResultsWithAccount()
    .then(function (user) {
      const profile = user.profile || {};
      const scholarships = profile.scholarships || [];

      $("profileTitle").textContent = "ملف " + user.name;
      $("profileName").textContent = user.name;
      $("profileEmail").textContent = user.email;
      $("profileScholarships").innerHTML = scholarships.length
        ? scholarships
            .map(function (s) {
              return '<span class="chip">🎓 ' + esc(s.name) + (s.discount_percentage !== null ? " — " + s.discount_percentage + "%" : "") + "</span>";
            })
            .join("")
        : '<span class="muted">لا توجد منح مسجلة.</span>';

      renderDesires(profile.desires_result || null);
      renderSkills(profile.skills_result, profile.skills_percents);

      $("profileLoading").classList.add("hidden");
      $("profileContent").classList.remove("hidden");
    })
    .catch(function (error) {
      if (error.status === 401) {
        requireLogin();
        return;
      }
      $("profileLoading").textContent = "تعذّر تحميل ملفك. حدّث الصفحة للمحاولة مرة أخرى.";
    });
})();

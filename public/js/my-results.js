/*
 * نتائجي: يعرض نتائج اختبار التوجيه التي حفظها الطالب، مع منحه الدراسية.
 * يستخدم بيانات data.js (MAJORS, UNIVERSITIES) لعرض المعلومات الحالية لكل تخصص.
 */
(function () {
  "use strict";

  if (!requireLogin()) return;

  const list = document.getElementById("savedResults");
  const title = document.getElementById("resultsTitle");
  const chips = document.getElementById("scholarshipChips");

  function majorById(id) {
    return MAJORS.find(function (m) {
      return m.id === id;
    });
  }

  function renderResult(result) {
    const major = majorById(result.major_id);
    const name = major ? major.name : result.name;
    const icon = major ? major.icon : result.icon || "🎓";
    const category = major ? major.category : result.category || "";

    const unis = major
      ? major.universities
          .map(getUniversity)
          .filter(Boolean)
          .map(function (u) {
            return '<span class="pill">' + esc(u.name) + " · " + esc(u.city) + "</span>";
          })
          .join("")
      : '<p class="muted">لم يعد هذا التخصص متوفرًا في الدليل.</p>';

    const reasons = result.reasons
      .slice(0, 3)
      .map(function (r) {
        return "<li>" + esc(r) + "</li>";
      })
      .join("");

    return (
      '<article class="card result-card">' +
      '<div class="score-ring" style="--p:' + Number(result.score) + '"><span>' + Number(result.score) + "%</span></div>" +
      "<div>" +
      (category ? "<span class='tag'>" + esc(category) + "</span>" : "") +
      "<h3>" + esc(icon) + " " + esc(name) + "</h3>" +
      "<ul>" + reasons + "</ul>" +
      "<div class='uni-grid'>" + unis + "</div>" +
      "</div>" +
      "<div><p class='muted'>" +
      (major ? "حد أدنى تقريبي: " + esc(major.minGpa) + "<br>" + esc(COST_LABELS[major.cost] || "") + "<br>" + esc(major.duration) : "") +
      "</p></div></article>"
    );
  }

  function renderAssessment(assessment) {
    const a = assessment.answers || {};
    const date = new Date(assessment.created_at).toLocaleDateString("ar", { year: "numeric", month: "long", day: "numeric" });
    const summary =
      "معدل " + (a.gpa !== null && a.gpa !== undefined ? Number(a.gpa).toFixed(1) : "—") +
      "، فرع " + esc(getStreamLabel(a.stream)) +
      "، السكن في " + esc(a.village ? a.village + " (" + (a.city || "—") + ")" : a.city || "—");

    return (
      '<div class="wizard-card" style="margin-bottom: 24px" data-assessment="' + assessment.id + '">' +
      '<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">' +
      "<h2 style='margin:0'>نتيجة " + esc(date) + "</h2>" +
      '<button type="button" class="btn btn-ghost" data-delete="' + assessment.id + '">حذف</button>' +
      "</div>" +
      "<p class='muted'>" + summary + "</p>" +
      "<div class='results-list'>" + assessment.results.map(renderResult).join("") + "</div>" +
      "</div>"
    );
  }

  // بطاقة نتيجة اختبار الميول والهوايات المحفوظة في الحساب، أو دعوة لإجرائه.
  function renderDesiresCard(desires) {
    const card = document.getElementById("desiresCard");
    if (!card) return;

    card.innerHTML =
      '<div class="wizard-card" style="margin-bottom: 24px">' +
      '<div class="test-card-head"><h2>ميولي وهواياتي</h2>' +
      (desires ? '<span class="test-done">أكملت الاختبار ✓</span>' : "") +
      "</div>" +
      (desires
        ? '<div id="desiresCardBars"></div>'
        : "<p class='muted'>لم تُجرِ اختبار الميول والهوايات بعد. هو اختياري، ونتيجته ترفع دقة ترتيب التخصصات.</p>") +
      '<div class="test-actions">' +
      (desires ? "" : '<a class="btn btn-primary" href="desires-test.html?from=profile">ابدأ الاختبار</a>') +
      '<a class="btn btn-ghost" href="profile.html">ملفي</a>' +
      "</div></div>";

    if (desires) renderDesireBars(document.getElementById("desiresCardBars"), desires, 3);
  }

  function render(assessments) {
    if (!assessments.length) {
      list.innerHTML =
        '<div class="wizard-card"><h2>لا توجد نتائج محفوظة بعد</h2>' +
        "<p class='muted'>أكمل اختبار التوجيه ثم اضغط \"احفظ النتيجة\" لتظهر هنا.</p>" +
        '<a class="btn btn-primary" href="assess.html">ابدأ اختبار التوجيه</a></div>';
      return;
    }
    list.innerHTML = assessments.map(renderAssessment).join("");
  }

  list.addEventListener("click", function (e) {
    const button = e.target.closest("[data-delete]");
    if (!button || !window.confirm("حذف هذه النتيجة نهائيًا؟")) return;

    Api.del("/assessments/" + button.dataset.delete)
      .then(load)
      .catch(function () {
        window.alert("تعذّر حذف النتيجة. حاول مرة أخرى.");
      });
  });

  function load() {
    return Promise.all([Api.get("/user"), Api.get("/assessments")])
      .then(function (responses) {
        const user = responses[0].data;
        title.textContent = "نتائجك المحفوظة يا " + user.name;

        const scholarships = (user.profile && user.profile.scholarships) || [];
        chips.innerHTML = scholarships
          .map(function (s) {
            return '<span class="chip">🎓 ' + esc(s.name) + (s.discount_percentage !== null ? " — " + s.discount_percentage + "%" : "") + "</span>";
          })
          .join("");

        if (user.profile) renderDesiresCard(user.profile.desires_result);

        render(responses[1].data);
      })
      .catch(function (error) {
        if (error.status === 401) {
          requireLogin();
          return;
        }
        list.innerHTML = '<p class="muted">تعذّر تحميل نتائجك. حدّث الصفحة للمحاولة مرة أخرى.</p>';
      });
  }

  load();
})();

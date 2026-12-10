/*
 * ملفي: بيانات الطالب ومنحه، ونتيجتا الاختبارين الاختياريين المحفوظتان في حسابه
 * (الميول والهوايات، والمهارات) مع رابط لإجراء كل اختبار أو إعادته، ورأيه في الموقع.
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

  /*
   * رأيي في الموقع: نجوم من 1 إلى 5 ونص قصير. رأي واحد لكل طالب، والإرسال مرة أخرى يعدّله.
   * الصفحة الرئيسية تعرض الآراء ذات 4 و5 نجوم باسم الطالب الأول فقط.
   */
  function initFeedback() {
    const stars = Array.from($("feedbackStars").querySelectorAll("button"));
    const message = $("feedbackMessage");
    const saveBtn = $("feedbackSave");
    const deleteBtn = $("feedbackDelete");
    let rating = 0;

    function setRating(value) {
      rating = value;
      stars.forEach(function (star) {
        const on = Number(star.dataset.value) <= value;
        star.classList.toggle("on", on);
        star.setAttribute("aria-checked", String(Number(star.dataset.value) === value));
      });
    }

    function setStatus(text, isError) {
      $("feedbackStatus").textContent = text;
      $("feedbackStatus").className = "feedback-status" + (isError ? " error" : "");
    }

    function updateCount() {
      $("feedbackCount").textContent = message.value.length + " / 500";
    }

    // feedback = رأي الطالب المحفوظ أو null.
    function show(feedback) {
      setRating(feedback ? feedback.rating : 0);
      message.value = feedback ? feedback.message : "";
      updateCount();
      $("feedbackBadge").classList.toggle("hidden", !feedback);
      deleteBtn.classList.toggle("hidden", !feedback);
      saveBtn.textContent = feedback ? "تحديث رأيي" : "إرسال رأيي";

      if (feedback && feedback.is_hidden) {
        setStatus("أخفت إدارة الموقع رأيك من الصفحة الرئيسية.");
      } else if (feedback) {
        setStatus(feedback.rating >= 4 ? "رأيك ظاهر في الصفحة الرئيسية." : "شكرًا لصراحتك! وصل رأيك إلى فريق الموقع.");
      } else {
        setStatus("");
      }
    }

    stars.forEach(function (star) {
      star.addEventListener("click", function () {
        setRating(Number(star.dataset.value));
      });
    });
    message.addEventListener("input", updateCount);

    saveBtn.addEventListener("click", function () {
      const text = message.value.trim();
      if (!rating) {
        setStatus("اختر تقييمًا من نجمة إلى 5 نجوم.", true);
        return;
      }
      if (text.length < 3) {
        setStatus("اكتب رأيك في جملة قصيرة على الأقل.", true);
        return;
      }

      saveBtn.disabled = true;
      Api.put("/feedback/mine", { rating: rating, message: text })
        .then(function (res) {
          show(res.feedback);
        })
        .catch(function (error) {
          setStatus(error.status === 422 ? "تحقّق من التقييم والنص ثم أعد المحاولة." : "تعذّر حفظ رأيك. حاول مرة أخرى.", true);
        })
        .finally(function () {
          saveBtn.disabled = false;
        });
    });

    deleteBtn.addEventListener("click", function () {
      if (!window.confirm("حذف رأيك من الموقع؟")) return;
      Api.del("/feedback/mine")
        .then(function () {
          show(null);
          setStatus("حُذف رأيك.");
        })
        .catch(function () {
          setStatus("تعذّر حذف رأيك. حاول مرة أخرى.", true);
        });
    });

    Api.get("/feedback/mine")
      .then(function (res) {
        show(res.feedback);
      })
      .catch(function () {
        setStatus("تعذّر تحميل رأيك السابق.", true);
      });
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

      initFeedback();
      // رابط "شارك رأيك" في الصفحة الرئيسية يفتح الصفحة على هذا القسم.
      if (window.location.hash === "#feedback") $("feedback").scrollIntoView({ behavior: "smooth", block: "start" });
    })
    .catch(function (error) {
      if (error.status === 401) {
        requireLogin();
        return;
      }
      $("profileLoading").textContent = "تعذّر تحميل ملفك. حدّث الصفحة للمحاولة مرة أخرى.";
    });
})();

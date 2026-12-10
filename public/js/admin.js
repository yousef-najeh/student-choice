/*
 * لوحة الإدارة. آراء الطلاب لها قائمة خاصة بها (إخفاء وحذف فقط) في آخر الملف.
 * كل قسم آخر (تخصصات، جامعات، كليات، فروع، قرى، أسعار مواصلات، منح، طلاب) معرّف بإعدادات
 * بسيطة: الرابط في الـ API، حقول النموذج، وأعمدة الجدول. الدالة section() تتولى
 * التحميل والتعديل والحفظ والحذف لكل الأقسام بنفس الطريقة.
 *
 * يعتمد على api.js (Api, esc, requireAdmin) وعلى data.js (DESIRES, SKILLS, COST_LABELS).
 */
(function () {
  "use strict";

  if (!requireAdmin()) return;

  // بيانات القوائم المنسدلة والاختيارات، تُحدَّث بعد أي حفظ يغيّرها.
  const lookups = { fields: [], degrees: [], branches: [], cities: [], institutions: [], scholarships: [] };

  const AREA_LABELS = { westbank: "الضفة الغربية", gaza: "غزة" };
  const DISTANCE_LABELS = { close: "قريبة", medium: "متوسطة", far: "بعيدة" };

  const $ = (id) => document.getElementById(id);

  // ---------- Helpers ----------

  function toast(message, isError) {
    const el = document.createElement("div");
    el.className = "admin-toast" + (isError ? " error" : "");
    el.textContent = message;
    document.body.appendChild(el);
    setTimeout(() => el.remove(), 3000);
  }

  function options(items, label, emptyLabel) {
    return (emptyLabel !== undefined ? '<option value="">' + esc(emptyLabel) + "</option>" : "") +
      items.map((i) => '<option value="' + esc(i.id) + '">' + esc(label(i)) + "</option>").join("");
  }

  function choices(items, label) {
    return items.map((i) => '<button type="button" class="choice" data-value="' + esc(i.id) + '">' + esc(label(i)) + "</button>").join("") ||
      '<p class="muted">لا توجد عناصر بعد.</p>';
  }

  // نص مفصول بفواصل (عربية أو إنجليزية) ⇄ قائمة.
  const splitList = (text) => text.split(/[,،]/).map((s) => s.trim()).filter(Boolean);

  function pager(el, res, load) {
    const meta = res.meta || res;
    const current = meta.current_page || 1;
    const last = meta.last_page || 1;
    el.innerHTML = last <= 1 ? "" :
      '<button type="button" class="btn btn-ghost btn-sm" data-page="' + (current - 1) + '"' + (current <= 1 ? " disabled" : "") + ">السابق</button>" +
      "<span class='muted'>صفحة " + current + " من " + last + "</span>" +
      '<button type="button" class="btn btn-ghost btn-sm" data-page="' + (current + 1) + '"' + (current >= last ? " disabled" : "") + ">التالي</button>";
    el.onclick = (e) => {
      const b = e.target.closest("[data-page]");
      if (b && !b.disabled) load(Number(b.dataset.page));
    };
  }

  // كل الأزرار داخل حاويات الاختيار تعمل كمفاتيح تشغيل/إيقاف.
  document.addEventListener("click", (e) => {
    const choice = e.target.closest(".choices .choice");
    if (choice) choice.classList.toggle("selected");
  });

  /*
   * أنواع الحقول:
   *   text      نص (فارغ ⇐ null)        number  رقم (فارغ ⇐ null)
   *   select    رقم من قائمة (فارغ ⇐ null)   plain  قيمة نصية من قائمة (فارغ ⇐ null)
   *   ids       اختيارات متعددة بأرقام       codes  اختيارات متعددة بنصوص (رموز)
   *   list      نص مفصول بفواصل ⇄ قائمة      password  تُرسل فقط إذا لم تكن فارغة
   * get(item) اختياري: لقراءة القيمة من العنصر عند التعديل إذا لم تكن item[prop].
   */
  function readField(f) {
    const el = $(f.id);
    switch (f.type) {
      case "number":
        return el.value === "" ? null : Number(el.value);
      case "select":
        return el.value === "" ? null : parseInt(el.value, 10);
      case "plain":
        return el.value === "" ? null : el.value;
      case "ids":
      case "codes":
        return Array.from(el.querySelectorAll(".choice.selected")).map((b) =>
          f.type === "ids" ? parseInt(b.dataset.value, 10) : b.dataset.value);
      case "list":
        return splitList(el.value);
      default:
        return el.value.trim() === "" ? null : el.value.trim();
    }
  }

  function fillField(f, item) {
    const el = $(f.id);
    const value = f.get ? f.get(item) : item ? item[f.prop] : null;
    if (f.type === "ids" || f.type === "codes") {
      const selected = new Set((value || []).map(String));
      el.querySelectorAll(".choice").forEach((b) => b.classList.toggle("selected", selected.has(b.dataset.value)));
    } else if (f.type === "list") {
      el.value = (value || []).join("، ");
    } else if (f.type === "password") {
      el.value = "";
    } else {
      el.value = value === null || value === undefined ? "" : value;
    }
  }

  function section(cfg) {
    const card = $(cfg.card);
    const idInput = $(cfg.idInput);
    const errorBox = $(cfg.error);
    const rows = $(cfg.rows);
    let page = 1;
    let byId = {};

    function showError(message) {
      errorBox.textContent = message;
      errorBox.classList.toggle("show", Boolean(message));
    }

    async function load(p) {
      page = p || page;
      const res = await Api.get(cfg.endpoint + "?page=" + page);
      byId = Object.fromEntries(res.data.map((item) => [item.id, item]));
      rows.innerHTML = res.data.map((item) =>
        "<tr>" + cfg.cells(item).map((c) => "<td>" + c + "</td>").join("") +
        '<td><div class="row-actions">' +
        (cfg.extraActions ? cfg.extraActions(item) : "") +
        '<button type="button" class="btn btn-ghost btn-sm" data-edit="' + item.id + '">تعديل</button>' +
        '<button type="button" class="btn btn-danger btn-sm" data-delete="' + item.id + '">حذف</button>' +
        "</div></td></tr>"
      ).join("") || '<tr><td colspan="9" class="muted">لا توجد بيانات بعد.</td></tr>';
      pager($(cfg.pager), res, load);
    }

    function reset() {
      idInput.value = "";
      cfg.fields.forEach((f) => fillField(f, null));
      showError("");
    }

    function edit(id) {
      const item = byId[id];
      idInput.value = item.id;
      cfg.fields.forEach((f) => fillField(f, item));
      showError("");
      card.scrollIntoView({ behavior: "smooth", block: "start" });
    }

    async function save() {
      showError("");
      const payload = {};
      cfg.fields.forEach((f) => {
        const value = readField(f);
        if (f.type === "password" && !value) return;
        payload[f.prop] = value;
      });

      const id = idInput.value;
      try {
        if (id) await Api.put(cfg.endpoint + "/" + id, payload);
        else await Api.post(cfg.endpoint, payload);
        reset();
        await Promise.all([load(), cfg.changesLookups ? refreshLookups() : null]);
        toast("تم الحفظ ✓");
      } catch (e) {
        showError("تعذّر الحفظ: " + e.message);
        toast("تعذّر الحفظ", true);
      }
    }

    async function remove(id) {
      if (!window.confirm(cfg.deleteConfirm)) return;
      try {
        await Api.del(cfg.endpoint + "/" + id);
        await Promise.all([load(), cfg.changesLookups ? refreshLookups() : null]);
        toast("تم الحذف");
      } catch (e) {
        toast("تعذّر الحذف: " + e.message, true);
      }
    }

    card.querySelector("[data-save]").addEventListener("click", save);
    card.querySelector("[data-reset]").addEventListener("click", reset);
    rows.addEventListener("click", async (e) => {
      const button = e.target.closest("button");
      if (!button) return;
      if (button.dataset.edit) edit(button.dataset.edit);
      else if (button.dataset.delete) remove(button.dataset.delete);
      else if (cfg.onAction) {
        try {
          await cfg.onAction(button, byId[button.dataset.id]);
          await load();
        } catch (err) {
          toast("تعذّر تنفيذ العملية: " + err.message, true);
        }
      }
    });

    return { load };
  }

  const cityName = (id) => (lookups.cities.find((c) => c.id === id) || {}).name || "";

  // ---------- Sections ----------

  const majors = section({
    endpoint: "/admin/majors", card: "majorCard", idInput: "majorId", error: "majorError", rows: "majorRows", pager: "majorPager",
    deleteConfirm: "حذف هذا التخصص نهائيًا؟",
    fields: [
      { id: "majorName", prop: "name", type: "text" },
      { id: "majorField", prop: "field_of_study_id", type: "select" },
      { id: "majorDegree", prop: "degree_level_id", type: "select" },
      { id: "majorIcon", prop: "icon", type: "text" },
      { id: "majorDuration", prop: "study_duration_text", type: "text" },
      { id: "majorMinGpa", prop: "min_gpa_to_apply", type: "number" },
      { id: "majorCost", prop: "cost_level", type: "plain" },
      { id: "majorSummary", prop: "summary", type: "text" },
      { id: "majorCareers", prop: "careers", type: "list" },
      { id: "majorStreams", prop: "tawjihi_branch_ids", type: "ids" },
      { id: "majorDesires", prop: "desires", type: "codes" },
      { id: "majorSkills", prop: "skills", type: "codes" },
      { id: "majorUniversities", prop: "institution_ids", type: "ids", get: (m) => (m ? m.offerings.map((o) => o.institution_id) : []) },
    ],
    cells: (m) => [
      esc((m.icon || "🎓") + " " + m.name),
      esc(m.field_of_study || ""),
      esc(m.offerings.length),
      esc(m.min_gpa_to_apply ?? "—"),
    ],
  });

  const institutions = section({
    endpoint: "/admin/institutions", card: "institutionCard", idInput: "institutionId", error: "institutionError", rows: "institutionRows", pager: "institutionPager",
    deleteConfirm: "حذف هذه الجامعة؟ ستُحذف كلياتها وفروعها، وتُزال من قائمة الجامعات في كل تخصص يُدرَّس فيها.",
    changesLookups: true,
    fields: [
      { id: "institutionName", prop: "name", type: "text" },
      { id: "institutionType", prop: "institution_type", type: "text" },
      { id: "institutionWebsite", prop: "official_website", type: "text" },
      { id: "institutionArea", prop: "area", type: "plain" },
      { id: "institutionCity", prop: "city_id", type: "select" },
      { id: "institutionFounded", prop: "founded", type: "number" },
      { id: "institutionSummary", prop: "summary", type: "text" },
      { id: "institutionStrengths", prop: "strengths", type: "list" },
    ],
    cells: (i) => [esc(i.name), esc(cityName(i.city_id)), esc(AREA_LABELS[i.area] || ""), esc(i.campuses.length), esc(i.faculties.length)],
  });

  const faculties = section({
    endpoint: "/admin/faculties", card: "facultyCard", idInput: "facultyId", error: "facultyError", rows: "facultyRows", pager: "facultyPager",
    deleteConfirm: "حذف هذه الكلية؟",
    fields: [
      { id: "facultyInstitution", prop: "institution_id", type: "select" },
      { id: "facultyName", prop: "name", type: "text" },
    ],
    cells: (f) => [esc(f.name), esc(f.institution ? f.institution.name : "")],
  });

  const campuses = section({
    endpoint: "/admin/campuses", card: "campusCard", idInput: "campusId", error: "campusError", rows: "campusRows", pager: "campusPager",
    deleteConfirm: "حذف هذا الفرع؟",
    fields: [
      { id: "campusInstitution", prop: "institution_id", type: "select" },
      { id: "campusCity", prop: "city_id", type: "select" },
      { id: "campusName", prop: "name", type: "text" },
    ],
    cells: (c) => [esc(c.institution ? c.institution.name : ""), esc(c.city ? c.city.name : ""), esc(c.name || "")],
  });

  // المواصلات: القرى (أجرتها إلى مدينتها) وأسعار المسارات بين المدن.
  const villages = section({
    endpoint: "/admin/villages", card: "villageCard", idInput: "villageId", error: "villageError", rows: "villageRows", pager: "villagePager",
    deleteConfirm: "حذف هذه القرية؟",
    fields: [
      { id: "villageCity", prop: "city_id", type: "select" },
      { id: "villageName", prop: "name", type: "text" },
      { id: "villageDistance", prop: "distance", type: "plain", get: (v) => (v ? v.distance : "close") },
      { id: "villagePrice", prop: "custom_price", type: "number" },
    ],
    cells: (v) => [
      esc(v.name),
      esc(v.city ? v.city.name : ""),
      esc(DISTANCE_LABELS[v.distance] || ""),
      esc(v.price + " شيكل" + (v.custom_price !== null ? " (سعر خاص)" : "")),
    ],
  });

  const cityRoutes = section({
    endpoint: "/admin/city-routes", card: "routeCard", idInput: "routeId", error: "routeError", rows: "routeRows", pager: "routePager",
    deleteConfirm: "حذف هذا السعر؟ لن تُحسب المواصلات بين هاتين المدينتين بعد ذلك.",
    fields: [
      { id: "routeCityA", prop: "city_a_id", type: "select" },
      { id: "routeCityB", prop: "city_b_id", type: "select" },
      { id: "routePrice", prop: "price", type: "number" },
    ],
    cells: (r) => [esc(r.city_a ? r.city_a.name : ""), esc(r.city_b ? r.city_b.name : ""), esc(r.price + " شيكل")],
  });

  const scholarships = section({
    endpoint: "/admin/scholarships", card: "scholarshipCard", idInput: "scholarshipId", error: "scholarshipError", rows: "scholarshipRows", pager: "scholarshipPager",
    deleteConfirm: "حذف هذه المنحة؟ ستُزال من كل الطلاب الحاصلين عليها.",
    changesLookups: true,
    fields: [
      { id: "scholarshipName", prop: "name", type: "text" },
      { id: "scholarshipDiscount", prop: "discount_percentage", type: "number" },
      { id: "scholarshipDescription", prop: "description", type: "text" },
      { id: "scholarshipNotes", prop: "eligibility_notes", type: "text" },
    ],
    cells: (s) => [esc(s.name), s.discount_percentage === null ? "—" : esc(s.discount_percentage + "%")],
  });

  const students = section({
    endpoint: "/admin/students", card: "studentCard", idInput: "studentId", error: "studentError", rows: "studentRows", pager: "studentPager",
    deleteConfirm: "حذف حساب هذا الطالب نهائيًا؟",
    fields: [
      { id: "studentName", prop: "name", type: "text" },
      { id: "studentEmail", prop: "email", type: "text" },
      { id: "studentPassword", prop: "password", type: "password" },
      { id: "studentScholarships", prop: "scholarship_ids", type: "ids", get: (u) => (u && u.profile ? u.profile.scholarships.map((s) => s.id) : []) },
    ],
    cells: (u) => [
      esc(u.name),
      '<span dir="ltr">' + esc(u.email) + "</span>",
      u.is_banned ? '<span class="badge-banned" title="' + esc(u.banned_reason || "") + '">موقوف</span>' : '<span class="badge-ok">نشط</span>',
    ],
    extraActions: (u) => u.is_banned
      ? '<button type="button" class="btn btn-ghost btn-sm" data-action="unban" data-id="' + u.id + '">إلغاء الإيقاف</button>'
      : '<button type="button" class="btn btn-danger btn-sm" data-action="ban" data-id="' + u.id + '">إيقاف</button>',
    onAction: async (button, user) => {
      if (button.dataset.action === "ban") {
        const reason = window.prompt("سبب الإيقاف (اختياري):", "");
        if (reason === null) return;
        await Api.post("/admin/students/" + user.id + "/ban", { reason: reason.trim() || null });
        toast("تم إيقاف الحساب");
      } else {
        await Api.post("/admin/students/" + user.id + "/unban", {});
        toast("تم إلغاء الإيقاف");
      }
    },
  });

  // ---------- Students' feedback (list only: hide/show and delete, no form) ----------

  const feedback = (function () {
    const rows = $("feedbackRows");
    let page = 1;

    async function load(p) {
      page = p || page;
      const res = await Api.get("/admin/feedback?page=" + page);
      rows.innerHTML = res.data.map((f) =>
        "<tr>" +
        "<td>" + esc(f.user ? f.user.name : "—") + (f.user ? '<br><span class="muted" dir="ltr">' + esc(f.user.email) + "</span>" : "") + "</td>" +
        '<td class="testimonial-stars">' + "★".repeat(f.rating) + "☆".repeat(5 - f.rating) + "</td>" +
        "<td>" + esc(f.message) + "</td>" +
        "<td>" + esc(new Date(f.updated_at).toLocaleDateString("ar-u-nu-latn")) + "</td>" +
        "<td>" + (f.is_hidden ? "مخفي" : f.rating >= 4 ? "ظاهر" : "لا يظهر (أقل من 4 نجوم)") + "</td>" +
        '<td><div class="row-actions">' +
        '<button type="button" class="btn btn-ghost btn-sm" data-toggle="' + f.id + '" data-hidden="' + (f.is_hidden ? 1 : 0) + '">' + (f.is_hidden ? "إظهار" : "إخفاء") + "</button>" +
        '<button type="button" class="btn btn-danger btn-sm" data-delete="' + f.id + '">حذف</button>' +
        "</div></td></tr>"
      ).join("") || '<tr><td colspan="6" class="muted">لا توجد آراء بعد.</td></tr>';
      pager($("feedbackPager"), res, load);
    }

    rows.addEventListener("click", async (e) => {
      const button = e.target.closest("button");
      if (!button) return;
      try {
        if (button.dataset.toggle) {
          const hide = button.dataset.hidden !== "1";
          await Api.put("/admin/feedback/" + button.dataset.toggle, { is_hidden: hide ? 1 : 0 });
          toast(hide ? "أُخفي الرأي من الصفحة الرئيسية" : "أصبح الرأي ظاهرًا");
        } else if (button.dataset.delete) {
          if (!window.confirm("حذف هذا الرأي نهائيًا؟")) return;
          await Api.del("/admin/feedback/" + button.dataset.delete);
          toast("تم الحذف");
        }
        await load();
      } catch (err) {
        toast("تعذّر تنفيذ العملية: " + err.message, true);
      }
    });

    return { load };
  })();

  // ---------- Lookups (dropdowns and choice lists) ----------

  async function refreshLookups() {
    const [fields, degrees, branches, cities, institutionsRes, scholarshipsRes] = await Promise.all([
      Api.get("/fields-of-study"),
      Api.get("/degree-levels"),
      Api.get("/tawjihi-branches"),
      Api.get("/cities"),
      Api.get("/admin/institutions?per_page=1000"),
      Api.get("/admin/scholarships?per_page=1000"),
    ]);
    Object.assign(lookups, { fields, degrees, branches, cities, institutions: institutionsRes.data, scholarships: scholarshipsRes.data });

    const name = (i) => i.name;
    const cityLabel = (c) => (c.region ? c.name + " (" + c.region.name + ")" : c.name);

    $("majorField").innerHTML = options(fields, name, "—");
    $("majorDegree").innerHTML = options(degrees, name, "—");
    $("majorCost").innerHTML = options(Object.keys(COST_LABELS).map((k) => ({ id: k, label: COST_LABELS[k] })), (c) => c.label, "—");
    $("majorStreams").innerHTML = choices(branches, name);
    $("majorDesires").innerHTML = choices(DESIRES, (d) => d.label);
    $("majorSkills").innerHTML = choices(SKILLS, (s) => s.label);
    $("majorUniversities").innerHTML = choices(lookups.institutions, name);

    $("institutionCity").innerHTML = options(cities, cityLabel, "—");
    $("facultyInstitution").innerHTML = options(lookups.institutions, name);
    $("campusInstitution").innerHTML = options(lookups.institutions, name);
    $("campusCity").innerHTML = options(cities, cityLabel);
    $("villageCity").innerHTML = options(cities, cityLabel);
    $("routeCityA").innerHTML = options(cities, cityLabel);
    $("routeCityB").innerHTML = options(cities, cityLabel);
    $("studentScholarships").innerHTML = choices(lookups.scholarships, (s) =>
      s.name + (s.discount_percentage !== null ? " (" + s.discount_percentage + "%)" : ""));
  }

  // ---------- Tabs & start ----------

  $("adminTabs").addEventListener("click", (e) => {
    const button = e.target.closest("[data-tab]");
    if (!button) return;
    document.querySelectorAll("#adminTabs [data-tab]").forEach((b) => b.classList.toggle("active", b === button));
    document.querySelectorAll(".admin-section").forEach((s) => {
      s.style.display = s.id === "tab-" + button.dataset.tab ? "" : "none";
    });
  });

  refreshLookups()
    .then(() => Promise.all([majors, institutions, faculties, campuses, villages, cityRoutes, scholarships, students, feedback].map((s) => s.load(1))))
    .catch((e) => toast("تعذّر تحميل البيانات: " + e.message, true));
})();

document.addEventListener("DOMContentLoaded", function () {
    const loginForm = document.getElementById("loginForm");
    const registerForm = document.getElementById("registerForm");
    const forgotForm = document.getElementById("forgotForm");
  
    function showMessage(message, type) {
      const messageElement = document.getElementById("authMessage");
  
      if (!messageElement) return;
  
      messageElement.textContent = message;
      messageElement.className = "auth-message " + type;
    }
  
    function isValidEmail(email) {
      return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
    }
  
    function getEmail() {
      return document.getElementById("email").value.trim();
    }

    // بعد تسجيل الدخول أو إنشاء الحساب: نحفظ نتيجة الاختبار المعلّقة (إن وُجدت)،
    // ثم ننتقل للصفحة التي طلبها المستخدم أو للصفحة المناسبة لدوره.
    async function finishAuth(data) {
      Api.setSession(data.token, data.user);

      if (data.user.role === "admin") {
        window.location.href = "admin.html";
        return;
      }

      const next = sessionStorage.getItem("nextStepAfterLogin");
      sessionStorage.removeItem("nextStepAfterLogin");

      const pending = sessionStorage.getItem("nextStepPendingResult");
      if (pending) {
        try {
          await Api.post("/assessments", JSON.parse(pending));
          sessionStorage.removeItem("nextStepPendingResult");
          window.location.href = "my-results.html";
          return;
        } catch (error) {
          console.error("تعذر حفظ النتيجة:", error);
          // الخادم رفض النتيجة (مثلًا حُذف تخصص منها): لا فائدة من إعادة المحاولة.
          if (error.status >= 400 && error.status < 500) {
            sessionStorage.removeItem("nextStepPendingResult");
          }
        }
      }

      window.location.href = next || "assess.html";
    }

    function apiErrorMessage(error) {
      const errors = (error.data && error.data.errors) || {};
      if (error.status === 403) {
        return "تم إيقاف حسابك." + (error.data && error.data.reason ? " السبب: " + error.data.reason : "");
      }
      if (errors.email && /taken/.test(errors.email[0])) {
        return "هذا البريد الإلكتروني مسجّل مسبقًا. سجّلي الدخول بدلًا من ذلك.";
      }
      if (error.status === 422 && errors.email) {
        return "البريد الإلكتروني أو كلمة السر غير صحيحة.";
      }
      if (error.status === 422) {
        return "تحقّقي من البيانات المدخلة: " + error.message;
      }
      return "تعذّر الاتصال بالخادم. حاولي مرة أخرى.";
    }
  
    if (loginForm) {
      loginForm.addEventListener("submit", function (event) {
        event.preventDefault();
  
        const email = getEmail();
        const password = document.getElementById("password").value;
  
        if (!isValidEmail(email)) {
          showMessage("أدخلي بريدًا إلكترونيًا صحيحًا.", "error");
          return;
        }
  
        if (!password) {
          showMessage("أدخلي كلمة السر.", "error");
          return;
        }
  
        Api.post("/login", { email: email, password: password })
          .then(finishAuth)
          .catch(function (error) {
            showMessage(apiErrorMessage(error), "error");
          });
      });
    }
  
    if (registerForm) {
      registerForm.addEventListener("submit", function (event) {
        event.preventDefault();
  
        const name = document.getElementById("name").value.trim();
        const email = getEmail();
        const password = document.getElementById("password").value;
        const confirmPassword =
          document.getElementById("confirmPassword").value;
  
        if (name.length < 2) {
          showMessage("أدخلي الاسم الكامل.", "error");
          return;
        }
  
        if (!isValidEmail(email)) {
          showMessage("أدخلي بريدًا إلكترونيًا صحيحًا.", "error");
          return;
        }
  
        if (password.length < 8) {
          showMessage("يجب أن تتكون كلمة السر من 8 أحرف على الأقل.", "error");
          return;
        }
  
        if (password !== confirmPassword) {
          showMessage("كلمتا السر غير متطابقتين.", "error");
          return;
        }
  
        Api.post("/register", {
          name: name,
          email: email,
          password: password,
          password_confirmation: confirmPassword,
        })
          .then(finishAuth)
          .catch(function (error) {
            showMessage(apiErrorMessage(error), "error");
          });
      });
    }
  
    if (forgotForm) {
      forgotForm.addEventListener("submit", function (event) {
        event.preventDefault();
  
        const email = getEmail();
  
        if (!isValidEmail(email)) {
          showMessage("أدخلي بريدًا إلكترونيًا صحيحًا.", "error");
          return;
        }
  
        showMessage(
          "واجهة الطلب جاهزة، لكن إرسال رابط الاستعادة يحتاج إلى خادم وبريد إلكتروني مرتبط بالنظام.",
          "error"
        );
      });
    }
  });
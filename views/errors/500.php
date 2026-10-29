<!DOCTYPE html>
<html lang="ar" dir="rtl">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>حدث خطأ | Next Step</title>
    <link rel="stylesheet" href="/css/style.css" />
  </head>
  <body>
    <div class="bg-pattern"></div>
    <main class="page">
      <section class="page-hero">
        <span class="kicker">خطأ</span>
        <h1>حدث خطأ غير متوقع</h1>
        <p class="muted">حاول مرة أخرى بعد قليل.</p>
        <p style="margin-top: 22px"><a class="btn btn-primary" href="/index.html">العودة للرئيسية</a></p>
        <?php if (! empty($error)): /* only passed when APP_DEBUG=true */ ?>
          <pre dir="ltr" style="text-align: start; white-space: pre-wrap; font-size: 0.75rem; margin-top: 22px"><?= e($error) ?></pre>
        <?php endif; ?>
      </section>
    </main>
  </body>
</html>

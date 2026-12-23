<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>起動中 | Stampippi</title>
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<style>
  body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", sans-serif;
         background: #f8fafc; color: #0f172a; min-height: 100vh;
         display: flex; align-items: center; justify-content: center; }
  .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 1rem;
          box-shadow: 0 1px 2px rgba(15, 23, 42, .05);
          max-width: 32rem; margin: 1rem; padding: 2rem; text-align: center; }
  .spinner { width: 3rem; height: 3rem; margin: 0 auto;
             border: 4px solid #e0e7ff; border-top-color: #4f46e5; border-radius: 50%;
             animation: spin 0.9s linear infinite; }
  @keyframes spin { to { transform: rotate(360deg); } }
  h1 { font-size: 1.25rem; font-weight: 800; margin: 1rem 0 .5rem; }
  p { font-size: .875rem; line-height: 1.75; color: #475569; margin: 0; }
  .elapsed { font-size: .75rem; color: #94a3b8; margin-top: .75rem; }
  a.retry { display: inline-block; margin-top: 1rem; font-size: .875rem; color: #4f46e5; }
</style>
</head>
<body>
  <div class="card">
    <div class="spinner" role="status" aria-label="読み込み中"></div>
    <h1>データベースを起動中です</h1>
    <p>しばらくアクセスがなかったため、データベースの起動に少し時間がかかっています。<br>
       起動が完了したら自動でページを表示します。そのままお待ちください。</p>
    <p class="elapsed"><span id="elapsed">0</span>秒経過</p>
    <a class="retry" href="{{ $target }}">今すぐ再試行する</a>
  </div>
<script>
  // Poll the wake endpoint until the database answers, then move on to
  // the page the user originally requested.
  const target = @json($target);
  const startedAt = Date.now();

  setInterval(() => {
    document.getElementById('elapsed').textContent =
      Math.floor((Date.now() - startedAt) / 1000);
  }, 500);

  async function poll() {
    try {
      const res = await fetch('/__db-wake', { headers: { 'Accept': 'application/json' } });
      if (res.ok) {
        const data = await res.json();
        if (data.ready) {
          location.replace(target);
          return;
        }
      }
    } catch (e) {
      // Network hiccup while waking: keep polling.
    }
    setTimeout(poll, 3000);
  }

  setTimeout(poll, 1000);
</script>
</body>
</html>

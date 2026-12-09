/*
 * The chat assistant: a round button in the corner of the page that opens a
 * small chat panel. Logged-in students only.
 *
 * The conversation lives in sessionStorage, so it follows the student from
 * page to page and is gone when the tab is closed (or on logout). Each
 * question is sent with the conversation so far to POST /api/chat, which
 * passes it to the AI model and stores nothing.
 *
 * Load it after api.js. It adds its own stylesheet (css/chat.css).
 */
(function () {
  const STORAGE_KEY = 'nextStepChat';
  const HISTORY = 20; // messages sent with each question; the server keeps the same number

  const css = document.createElement('link');
  css.rel = 'stylesheet';
  css.href = 'css/chat.css';
  document.head.appendChild(css);

  const root = document.createElement('div');
  root.className = 'chat-widget';
  root.innerHTML = `
    <section class="chat-panel" id="chatPanel" hidden aria-label="مساعد Next Step">
      <header class="chat-head">
        <strong>مساعد Next Step</strong>
        <span class="chat-head-actions">
          <button type="button" class="chat-new">محادثة جديدة</button>
          <button type="button" class="chat-close" aria-label="إغلاق">&times;</button>
        </span>
      </header>
      <div class="chat-log" aria-live="polite"></div>
      <form class="chat-form">
        <textarea rows="1" maxlength="2000" placeholder="اكتب سؤالك هنا…" aria-label="سؤالك"></textarea>
        <button type="submit">إرسال</button>
      </form>
    </section>
    <button type="button" class="chat-toggle" aria-controls="chatPanel" aria-expanded="false" title="اسأل المساعد">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 3C6.5 3 2 6.6 2 11c0 2.4 1.3 4.5 3.4 6L4.6 21l4.3-2.4c1 .3 2 .4 3.1.4 5.5 0 10-3.6 10-8s-4.5-8-10-8Zm-4 9.3a1.3 1.3 0 1 1 0-2.6 1.3 1.3 0 0 1 0 2.6Zm4 0a1.3 1.3 0 1 1 0-2.6 1.3 1.3 0 0 1 0 2.6Zm4 0a1.3 1.3 0 1 1 0-2.6 1.3 1.3 0 0 1 0 2.6Z"/></svg>
    </button>`;
  document.body.appendChild(root);

  const panel = root.querySelector('.chat-panel');
  const toggle = root.querySelector('.chat-toggle');
  const log = root.querySelector('.chat-log');
  const form = root.querySelector('.chat-form');
  const input = form.querySelector('textarea');
  const sendBtn = form.querySelector('button');

  let history = load();
  let busy = false;

  function load() {
    try {
      const saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY));
      return Array.isArray(saved) ? saved : [];
    } catch (e) {
      return [];
    }
  }

  function save() {
    sessionStorage.setItem(STORAGE_KEY, JSON.stringify(history));
  }

  function scrollDown() {
    log.scrollTop = log.scrollHeight;
  }

  /** Add a chat bubble. textContent keeps the model's text from being read as HTML. */
  function addMessage(role, text) {
    const div = document.createElement('div');
    div.className = `chat-msg ${role}`;
    div.textContent = text;
    log.appendChild(div);
    scrollDown();
    return div;
  }

  function addNote(text, isError) {
    const p = document.createElement('p');
    p.className = isError ? 'chat-note error' : 'chat-note';
    p.textContent = text;
    log.appendChild(p);
    scrollDown();
    return p;
  }

  function render() {
    log.innerHTML = '';

    if (!Api.getToken()) {
      form.hidden = true;
      root.querySelector('.chat-new').hidden = true;
      addNote('سجّل الدخول لتتحدث مع المساعد.');
      const login = document.createElement('button');
      login.type = 'button';
      login.className = 'chat-login';
      login.textContent = 'تسجيل الدخول';
      login.addEventListener('click', requireLogin);
      log.appendChild(login);
      return;
    }

    form.hidden = false;
    root.querySelector('.chat-new').hidden = false;
    addMessage('assistant', 'مرحبًا! أنا مساعد Next Step. اسألني عن التخصصات والجامعات، أو عن اختبارات الموقع.');
    addNote('إجابات المساعد استرشادية وقد تحتوي أخطاء، فتأكّد من المعلومات المهمة لدى الجامعة.');
    history.forEach((m) => addMessage(m.role, m.content));
  }

  function open(isOpen) {
    panel.hidden = !isOpen;
    toggle.setAttribute('aria-expanded', String(isOpen));
    if (isOpen) {
      scrollDown();
      if (!form.hidden) input.focus();
    }
  }

  async function send(text) {
    busy = true;
    sendBtn.disabled = true;

    history.push({ role: 'user', content: text });
    const question = addMessage('user', text);
    const typing = addMessage('assistant typing', 'يكتب…');

    try {
      const data = await Api.post('/chat', { messages: history.slice(-HISTORY) });
      history.push({ role: 'assistant', content: data.reply });
      save();
      typing.remove();
      addMessage('assistant', data.reply);
    } catch (err) {
      // Take the question back out so it can be edited and sent again.
      history.pop();
      typing.remove();
      question.remove();
      input.value = text;
      if (err.status === 401) {
        render();
      } else {
        addNote(err.message || 'حدث خطأ. حاول مرة أخرى.', true);
      }
    } finally {
      busy = false;
      sendBtn.disabled = false;
      if (!form.hidden) input.focus();
    }
  }

  render();

  toggle.addEventListener('click', () => open(panel.hidden));
  root.querySelector('.chat-close').addEventListener('click', () => open(false));

  root.querySelector('.chat-new').addEventListener('click', () => {
    if (busy) return;
    history = [];
    save();
    render();
    input.focus();
  });

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const text = input.value.trim();
    if (!text || busy) return;
    input.value = '';
    input.style.height = '';
    send(text);
  });

  // Enter sends; Shift+Enter starts a new line.
  input.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
      e.preventDefault();
      form.requestSubmit();
    }
  });

  // Grow the box with the text, up to the max-height in chat.css.
  input.addEventListener('input', () => {
    input.style.height = '';
    input.style.height = `${input.scrollHeight}px`;
  });
})();

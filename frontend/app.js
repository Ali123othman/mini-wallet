const $ = (id) => document.getElementById(id);

async function api(path, body) {
  const headers = { 'Content-Type': 'application/json' };
  const token = sessionStorage.getItem('token');
  if (token) headers.Authorization = 'Bearer ' + token;
  const res = await fetch(path, {
    method: body ? 'POST' : 'GET',
    headers,
    body: body ? JSON.stringify(body) : undefined,
  });
  const data = await res.json().catch(() => ({ error: 'Service unavailable' }));
  if (res.status === 401 && token) logout();
  if (!res.ok) throw new Error(data.error || 'Request failed');
  return data;
}

const show = (text) => { $('message').textContent = text; };

function logout() {
  sessionStorage.clear();
  render();
}

async function render() {
  const loggedIn = !!sessionStorage.getItem('token');
  $('auth').hidden = loggedIn;
  $('app').hidden = !loggedIn;
  if (!loggedIn) return;
  $('name').textContent = sessionStorage.getItem('name');

  // Each part loads on its own: if one service is down, the other still works.
  api('/api/wallet/balance')
    .then((d) => { $('balance').textContent = d.balance; })
    .catch(() => { $('balance').textContent = 'unavailable'; })
    .then(() => api('/api/history'))
    .then((d) => fill(d.items.map((i) => `${i.date}  ${i.text}  ${i.amount}$`), 'No operations yet'))
    .catch(() => fill([], 'History is unavailable right now'));
}

function fill(lines, emptyText) {
  $('history').replaceChildren(...(lines.length ? lines : [emptyText]).map((line) => {
    const li = document.createElement('li');
    li.textContent = line;   // textContent, never innerHTML, for user data
    return li;
  }));
}

function onSubmit(id, handler) {
  $(id).addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = event.target;
    try {
      await handler(Object.fromEntries(new FormData(form)));
      form.reset();
    } catch (error) {
      show(error.message);
    }
  });
}

onSubmit('register', async (data) => show((await api('/api/users/register', data)).message));
onSubmit('login', async (data) => {
  const user = await api('/api/users/login', data);
  sessionStorage.setItem('token', user.token);
  sessionStorage.setItem('name', user.name);
  show('');
  render();
});
onSubmit('deposit', async (data) => { show((await api('/api/wallet/deposit', data)).message); render(); });
onSubmit('transfer', async (data) => { show((await api('/api/wallet/transfer', data)).message); render(); });
$('logout').addEventListener('click', () => { show(''); logout(); });
render();

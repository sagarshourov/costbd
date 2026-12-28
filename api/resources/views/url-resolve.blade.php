<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>Store URL resolver · CostBD</title>
<style nonce="{{ $nonce }}">
*{box-sizing:border-box}body{margin:0;background:#f4f7f6;color:#142f2e;font:15px/1.55 system-ui,sans-serif}header{background:#103c37;color:white}
nav,main{width:min(100% - 36px,900px);margin:auto}nav,.line,.actions{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
nav{height:70px}strong.brand{font-size:23px;letter-spacing:-1px}.brand span{color:#7ce6b6}nav small{color:#b4d7ce;border-left:1px solid #49706a;padding-left:14px}
nav button{margin-left:auto;color:#fff;border-color:#59827b;background:none;padding:6px 13px;font-size:13px}
main{padding:48px 0}.narrow{max-width:460px}section{padding:26px;background:#fff;border:1px solid #d4e2de;border-radius:15px;margin:20px 0;box-shadow:0 3px 10px #173c3405}
h1,h2,p{margin:0 0 10px}h1{font-size:clamp(26px,4vw,34px);letter-spacing:-1.1px;line-height:1.15}h2{font-size:18px;letter-spacing:-.3px}
p,small,.muted{color:#506863}label{display:block;font-size:14px;font-weight:600}input,button,select{font:inherit;color:inherit;border:1px solid #b7cbc6;border-radius:8px;padding:10px 14px;background:#fff}
input,select{width:100%;display:block;margin:6px 0 16px}button{cursor:pointer;font-weight:600}button:hover{filter:brightness(.95)}button:focus-visible,a:focus-visible,input:focus,select:focus{outline:3px solid #51bfa0;outline-offset:2px}
button:disabled{opacity:.55;cursor:default}.primary{background:#067558;border-color:#067558;color:white}.full{width:100%}.line{justify-content:space-between}.line label{flex:1;min-width:145px}.badge{font-size:13px;padding:5px 12px;background:#ddf6e9;border-radius:18px;color:#076446;font-weight:650}
.actions{margin:4px 0 14px}#notice{font-weight:550;overflow-wrap:anywhere}#notice.error{color:#a23220}#notice:empty{display:none}
progress{width:100%;height:10px;accent-color:#08795a}#results{list-style:none;margin:12px 0 0;padding:0;max-height:440px;overflow:auto}li{padding:12px 0;border-top:1px solid #e0e9e6;overflow-wrap:anywhere;font-size:14px}
li b{display:block;color:#067558}li.skipped b,li.paused b{color:#985407}a{color:#086b59}.narrow form{margin-top:24px}#note{margin-top:12px;font-size:14px}[hidden]{display:none!important}
@media(max-width:560px){section{padding:18px}main{padding:30px 0}.actions button{flex:1}nav small{font-size:12px}}
</style>
</head>
<body>
<header><nav><strong class="brand">Cost<span>BD</span></strong><small>Catalog tools</small>
@if($access !== 'guest')<button id="logout">Sign out</button>@endif
</nav></header>
<main class="{{ $access === 'admin' ? '' : 'narrow' }}">
@if($access === 'guest')
<section>
<h1>Admin sign-in</h1><p>Use your CostBD admin account to manage store URLs.</p>
<form id="login" method="post" action="/panel-api/login">
<label>Email address<input type="email" name="email" required maxlength="254" autocomplete="username"></label>
<label>Password<input type="password" name="password" required maxlength="128" autocomplete="current-password"></label>
<button class="primary full">Continue</button>
</form>
<form hidden id="verify" method="post" action="/panel-api/login-verify">
<label>Authenticator or recovery code<input name="code" maxlength="64" required autocomplete="one-time-code"></label>
<button class="primary full">Verify and sign in</button>
</form>
</section>
@elseif($access === 'denied')
<section><h1>Admin access required</h1><p>Sign in with an active CostBD administrator account. Set up two-factor authentication from the main admin panel before using this tool.</p></section>
@else
<div class="line"><h1>Store URL resolver</h1><span class="badge" id="pending">{{ number_format($count) }} {{ $count === 1 ? 'short link' : 'short links' }}</span></div>
<p>Replace price.bd links with HTTPS product URLs that match each offer’s store.</p>
<section>
<div class="line">
<label>Offers per run<select id="size"><option value="3">3 offers</option><option value="25">25 offers</option><option value="100">100 offers</option><option value="0">All remaining offers</option></select></label>
<label>Start after offer ID<input id="after" type="number" value="0" min="0" step="1" required></label>
</div>
<div class="actions">
<button id="preview">Preview links</button>
<button id="apply" class="primary">Update URLs</button>
<button id="stop" hidden>Pause</button>
</div>
<small>Preview leaves your catalog unchanged. Back up your database before updating. Keep this tab open during a run.</small>
</section>
<section>
<div class="line"><h2>Run results</h2><small id="summary">No run yet</small></div>
<progress id="progress" hidden value="0" max="1"></progress>
<p id="note">Start with a preview to check the destination links.</p>
<ol id="results"></ol>
</section>
@endif
<p role="status" id="notice" aria-live="polite"></p>
<noscript>Please enable JavaScript to use this page.</noscript>
</main>
<script nonce="{{ $nonce }}">
const el = id => document.getElementById(id);
let token = document.querySelector('meta[name="csrf-token"]').content;
function errorText(error) {
    el('notice').className = 'error';
    el('notice').textContent = error.message;
}
async function post(url, data) {
    const response = await fetch(url, {
        method:'POST', credentials:'same-origin', redirect:'error',
        headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':token},
        body:JSON.stringify(data)
    });
    const result = await response.json().catch(()=>null);
    if ([401,419].includes(response.status)) throw Error('Session expired. Reload this page to sign in.');
    if (response.status === 429) throw Error('Request limit reached. Wait a minute and try again.');
    if (!response.ok || !result) {
        const reason = response.status < 500 && result?.message;
        throw Error(reason || 'Unable to complete the request. Reload and check the last offer.');
    }
    if (result.csrf) token = result.csrf;
    return result;
}
el('logout')?.addEventListener('click', async () => {
    try { await post('/panel-api/logout',{}); location.reload(); } catch(e) { errorText(e); }
});
@if($access === 'guest')
for (const form of document.forms) {
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('button');
        button.disabled = true;
        el('notice').textContent = '';
        try {
            const data = Object.fromEntries(new FormData(form));
            if (form.id === 'login') data.role = 'admin';
            const result = await post(form.getAttribute('action'),data);
            form.reset();
            if (result.verification_required) {
                form.hidden = true;
                el('verify').hidden = false;
                el('verify').elements.code.focus();
            } else location.reload();
        } catch (e) { errorText(e); }
        finally { button.disabled = false; }
    });
}
@elseif($access === 'admin')
let remaining = {{ (int) $count }}, running = false, stop = false;
function controls(busy) {
    running = busy;
    for (const id of ['preview','apply','after','size','logout']) el(id).disabled = busy;
    el('stop').hidden = !busy;
    el('stop').disabled = false;
}
function log(row) {
    const item = document.createElement('li'), title = document.createElement('b');
    item.className = row.status;
    title.textContent = 'Offer #'+row.id+' · '+row.status;
    item.append(title);
    const split = row.message.indexOf(' -> ');
    if (split > 0 && ['updated','preview'].includes(row.status)) {
        const link = document.createElement('a');
        link.href = row.message.slice(split+4);
        link.textContent = link.href;
        link.rel = 'noopener noreferrer';
        link.target = '_blank';
        item.append(row.message.slice(0,split)+' → ', link);
    } else item.append(row.message);
    const list = el('results');
    list.prepend(item);
    if (list.children.length > 100) list.lastChild.remove();
}
el('stop').onclick = () => { stop = true; el('stop').disabled = true; el('note').textContent = 'Pausing after this lookup…'; };
async function run(mode) {
    if (running || !el('after').reportValidity()) return;
    let after = Number(el('after').value), limit = Number(el('size').value);
    const apply = mode === 'apply';
    if (apply && !confirm('Update '+(limit ? 'up to '+limit : 'all remaining')+' matching offer URLs after ID '+after+'? Each change is saved immediately.')) return;
    stop = false;
    controls(true);
    el('results').replaceChildren();
    el('notice').textContent = '';
    let done = 0, matched = 0, skipped = 0;
    const progress = el('progress');
    progress.hidden = false;
    progress.max = limit || Math.max(1,remaining);
    progress.value = 0;
    let ending = 'Batch complete.';
    el('summary').textContent = 'Starting…';
    try {
        while (!stop && (!limit || done < limit)) {
            el('note').textContent = 'Looking up the next link after offer #'+after+'…';
            const row = await post('/url_resolve',{mode,after,confirm:apply});
            if (row.status === 'done') { ending = 'No more short links after this ID.'; progress.max = done || 1; break; }
            log(row);
            if (row.status === 'paused') { ending = 'Paused. Retry later from the last completed ID.'; break; }
            after = row.id;
            done++;
            if (row.status === 'skipped') skipped++;
            else matched++;
            if (apply) el('after').value = after;
            if (row.status === 'updated') {
                remaining = Math.max(0,remaining-1);
                el('pending').textContent = remaining.toLocaleString()+(remaining===1?' short link':' short links');
            }
            progress.value = done;
            el('summary').textContent = done+' checked · '+matched+(apply?' updated':' matched')+' · '+skipped+' skipped';
            if (!stop && (!limit || done < limit)) await new Promise(resolve => setTimeout(resolve,1150));
        }
        if (!done) el('summary').textContent = '0 checked';
        if (stop) ending = 'Paused.';
        el('note').textContent = ending+' Last completed ID '+after+'. '+(apply?'Set the start ID to 0 to retry skipped links.':'Preview only. No URLs changed.')+(done>100?' Showing the last 100 results.':'');
    } catch (error) {
        el('note').textContent = 'Stopped after offer #'+after+'. Completed changes are saved.';
        errorText(error);
    } finally { controls(false); }
}
el('preview').onclick = () => run('preview');
el('apply').onclick = () => run('apply');
@endif
</script>
</body>
</html>

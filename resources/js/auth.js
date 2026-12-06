// RSYNC sign-in pages.
// The eye button ([data-pw-toggle]) shows or hides the password and says which (no inline onclick: Phase B CSP).
// window.togglePw stays for any old page that still calls it.
document.querySelectorAll('[data-pw-toggle]').forEach(b => b.addEventListener('click', () => window.togglePw(b)));
window.togglePw = function (btn) {
    const p = document.getElementById('pw');
    p.type = p.type === 'password' ? 'text' : 'password';
    if (btn instanceof HTMLElement) {
        const showing = p.type === 'text';
        btn.setAttribute('aria-pressed', showing ? 'true' : 'false');
        btn.setAttribute('aria-label', showing ? 'Hide password' : 'Show password');
        btn.querySelector('i')?.classList.replace(showing ? 'bx-show' : 'bx-hide', showing ? 'bx-hide' : 'bx-show');
    }
};

// Login: after a wrong password the page comes back with the email kept and the cursor in the password box
// (autofocus does this too; this covers browsers that skip autofocus). After a lock, the message
// changes once the wait is over, so nobody has to guess when to try again.
const loginError = document.getElementById('login-error');
if (loginError) {
    const pw = document.getElementById('pw');
    if (pw && document.activeElement !== pw) pw.focus();
    const wait = Number(loginError.dataset.lockSeconds || 0);
    if (wait > 0) {
        setTimeout(() => {
            loginError.classList.add('is-over');
            loginError.querySelector('p').textContent = 'You can try again now.';
        }, wait * 1000);
    }
}

// Registration: "I'm looking for a room" / "I rent out rooms" (radio buttons named role).
// The Plan choice appears only for people who rent out rooms (landlord or sublessor).
const roleRadios = [...document.querySelectorAll('input[type="radio"][name="role"]')];
const roleValue = () => roleRadios.find(r => r.checked)?.value ?? '';
const planField = document.getElementById('plan-field');
if (roleRadios.length && planField) {
    const planSelect = document.getElementById('plan');
    roleRadios.forEach(radio => radio.addEventListener('change', () => {
        const needsPlan = roleValue() === 'landlord' || roleValue() === 'sublessor';
        planField.hidden = !needsPlan;
        planSelect.disabled = !needsPlan;   // a hidden plan is not sent with the form
        planSelect.required = needsPlan;
    }));
}

// ---------- Messages under each field (register and new-password forms) ----------
// A field turns red with a short message when it is wrong; the server checks everything again.
const PW_RULES = {
    length: v => v.length >= 8,
    upper: v => /[A-Z]/.test(v),
    lower: v => /[a-z]/.test(v),
    number: v => /[0-9]/.test(v),
};

function emailProblem(v) {
    if (v === '') return 'Please enter your email.';
    if (!v.includes('@')) return 'Your email is missing the "@" sign, like name@gmail.com.';
    if (/\s/.test(v)) return 'Your email can\'t contain spaces.';
    const [user, domain = ''] = v.split('@');
    if (user === '') return 'Add your name before the "@", like name@gmail.com.';
    if (v.split('@').length > 2) return 'Your email can only have one "@" sign.';
    if (!/^[^.]+(\.[^.]+)*\.[a-z]{2,}$/i.test(domain)) return 'Check the part after the "@", like @gmail.com.';
    return '';
}

function passwordProblem(v) {
    if (v === '') return 'Please enter a password.';
    const missing = [];
    if (!PW_RULES.length(v)) missing.push('at least 8 characters');
    if (!PW_RULES.upper(v)) missing.push('an uppercase letter');
    if (!PW_RULES.lower(v)) missing.push('a lowercase letter');
    if (!PW_RULES.number(v)) missing.push('a number');
    return missing.length ? 'Your password needs ' + missing.join(', ') + '.' : '';
}

document.querySelectorAll('form[data-validate]').forEach(form => {
    const get = name => form.querySelector(`[name="${name}"]`);
    const email = get('email');
    const pw = get('password');
    const confirm = get('password_confirmation');
    const role = form.querySelector('input[type="radio"][name="role"]');   // the first choice carries the message
    const plan = form.querySelector('select[name="plan"]');
    const agree = form.querySelector('input[type="checkbox"][name="agree"]');   // sign-up: Terms and Privacy notice
    const rules = form.querySelector('[data-pw-rules]');
    const touched = new Set();

    // Shows (or clears) the message under one field. Returns true when the field is fine.
    function mark(input, problem) {
        if (!input) return true;
        const field = input.closest('.field');
        const msg = field.querySelector(`[data-msg-for="${input.name}"]`);
        if (msg) msg.textContent = problem;
        field.classList.toggle('invalid', problem !== '');
        field.classList.toggle('valid', problem === '' && input.value !== '');
        input.setAttribute('aria-invalid', problem !== '' ? 'true' : 'false');
        return problem === '';
    }

    function updateRules() {
        if (!rules || !pw) return;
        rules.querySelectorAll('li').forEach(li => {
            const met = PW_RULES[li.dataset.rule](pw.value);
            li.classList.toggle('met', met);
            li.classList.toggle('miss', !met && touched.has('password'));
            li.querySelector('i').className = met ? 'bx bx-check-circle' : (touched.has('password') ? 'bx bx-x-circle' : 'bx bx-circle');
        });
    }

    const checks = {
        email: () => mark(email, emailProblem(email.value.trim())),
        password: () => mark(pw, passwordProblem(pw.value)),
        password_confirmation: () => mark(confirm, confirm.value === '' ? 'Please type your password again.'
            : (confirm.value !== pw.value ? 'The passwords do not match.' : '')),
        role: () => mark(role, role && roleValue() === '' ? 'Please choose: looking for a room, or renting out rooms.' : ''),
        plan: () => mark(plan, plan && !plan.disabled && plan.value === '' ? 'Please choose a plan.' : ''),
        agree: () => mark(agree, agree && !agree.checked ? 'Please tick the box to agree to the Terms and conditions and the Privacy notice.' : ''),
    };
    const inputs = { email, password: pw, password_confirmation: confirm, role, plan, agree };

    Object.entries(inputs).forEach(([name, input]) => {
        if (!input) return;
        if (name === 'role') {
            // Radio buttons: no check when leaving them; picking one clears the message.
            roleRadios.forEach(r => r.addEventListener('change', () => { if (touched.has('role')) checks.role(); }));
            return;
        }
        if (input.type === 'checkbox') {
            // The consent box: no message when Tab passes it; ticking it clears a message from a send.
            input.addEventListener('change', () => { if (touched.has(name)) checks[name](); });
            return;
        }
        // Check when leaving a field, then live while fixing it (not while typing the first time).
        input.addEventListener('blur', () => {
            if (input.value !== '' || touched.has(name)) { touched.add(name); checks[name](); updateRules(); }
        });
        input.addEventListener(input.tagName === 'SELECT' || input.type === 'checkbox' ? 'change' : 'input', () => {
            if (name === 'password') updateRules();
            if (touched.has(name)) checks[name]();
            if (name === 'password' && touched.has('password_confirmation')) checks.password_confirmation();
        });
    });
    updateRules();

    form.addEventListener('submit', e => {
        let firstBad = null;
        Object.entries(inputs).forEach(([name, input]) => {
            if (!input || input.closest('[hidden]')) return;
            touched.add(name);
            if (!checks[name]() && !firstBad) firstBad = input;
        });
        updateRules();
        if (firstBad) {
            e.preventDefault();
            firstBad.focus();
        }
    });
});

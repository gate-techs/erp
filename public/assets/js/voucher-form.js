/**
 * Form of a receipt or a payment voucher (accounting::vouchers.form).
 *
 * The chosen party brings what is left on it. The amount typed on top is spread over the
 * documents, oldest first, and the rest goes on account; an amount typed on a document
 * changes the total. A receipt of a sales invoice pays invoices only, so nothing goes on account.
 */
document.addEventListener('DOMContentLoaded', function () {
  'use strict';

  const $ = window.jQuery;
  const form = document.getElementById('voucherForm');

  $('#voucher_entity').on('change', event => event.target.form.submit());
  if (!form) return;

  const data = JSON.parse(document.getElementById('voucherData').textContent);
  const find = id => document.getElementById(id);
  const total = find('voucher_total');
  const rows = find('documentRows');
  const account = find('account_id');
  const accounts = [...account.options];
  const money = value => Number(value).toLocaleString('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
  const thousandths = value => Math.round((Number(value) || 0) * 1000);

  let documents = [];
  let request;

  const partyType = () => $('#party_type').val();
  const isRefund = () => partyType() === 'student' && data.type === 'payment';
  const isOfInvoice = () => partyType() === 'customer' && Boolean($('#party_customer').val());

  /** Only the fields of the chosen party are shown and sent. */
  function showParty() {
    form.querySelectorAll('[data-party]').forEach(box => {
      const isOn = box.dataset.party === partyType();
      box.hidden = !isOn;
      box.querySelectorAll('select, input').forEach(field => (field.disabled = !isOn));
    });
    const needsAccount = (partyType() === 'customer' && !isOfInvoice()) || isRefund();
    find('party_name').readOnly = isOfInvoice();
    const box = form.querySelector('[data-account]');
    box.hidden = !needsAccount;
    account.disabled = !needsAccount;
  }

  /** A refund goes to a refund account, or takes from the credit of the student. */
  function fillAccounts(creditAccountId, hasCredit) {
    const allowed = isRefund()
      ? accounts.filter(option => !option.value || 'refund' in option.dataset || Number(option.value) === creditAccountId)
      : accounts;
    const chosen = Number(account.value) || data.accountId;

    account.replaceChildren(...allowed);
    const isAllowed = id => allowed.some(option => Number(option.value) === id && id);
    const first = allowed.find(option => 'refund' in option.dataset)?.value;
    account.value = isAllowed(chosen) ? chosen : isRefund() ? (hasCredit ? creditAccountId : first) || '' : '';
    $(account).trigger('change.select2');
  }

  function leftToRight(text) {
    const span = document.createElement('span');
    span.dir = 'ltr';
    span.textContent = text;
    return span;
  }

  function addRow(number, label, own) {
    const row = rows.insertRow();
    const name = row.insertCell();
    name.append(label);
    if (number) {
      const code = document.createElement('div');
      code.className = 'small text-muted';
      code.append(leftToRight(own.date ? `${number} · ${own.date}` : number));
      name.append(code);
    }
    ['due', 'paid', 'left'].forEach(key => {
      const cell = row.insertCell();
      cell.className = 'text-end';
      cell.append(leftToRight(own ? money(own[key]) : '—'));
    });

    const index = rows.rows.length - 1;
    const document_ = document.createElement('input');
    document_.type = 'hidden';
    document_.name = `lines[${index}][document]`;
    document_.value = number;
    const amount = document.createElement('input');
    amount.type = 'number';
    amount.name = `lines[${index}][amount]`;
    amount.className = 'form-control text-end';
    amount.min = 0;
    amount.step = 0.001;
    amount.setAttribute('aria-label', label);
    if (own) amount.max = own.left;
    row.insertCell().append(document_, amount);
  }

  const amounts = () => [...rows.querySelectorAll('input[type="number"]')];

  function showDocuments() {
    rows.replaceChildren();
    documents.forEach(own => addRow(own.number, own.label, own));
    if (!isOfInvoice()) addRow('', data.texts.onAccount, null);
    find('documentsBox').hidden = !documents.length;
  }

  function spread() {
    let left = thousandths(total.value);
    amounts().forEach((input, index) => {
      const share = index < documents.length ? Math.min(left, thousandths(documents[index].left)) : left;
      input.value = share > 0 ? (share / 1000).toFixed(3) : '';
      left -= share;
    });
  }

  function sum() {
    const all = amounts().reduce((sum_, input) => sum_ + thousandths(input.value), 0);
    total.value = all ? (all / 1000).toFixed(3) : '';
  }

  // ---- Commission of the platform (receipts only) ----
  const commission = find('commission_amount');
  const commissionAccount = find('commission_account_id');
  // What was saved or sent before is not changed
  let isCommissionTyped = data.keepCostCenter;

  function showCommission() {
    if (!commission) return;
    const hasCommission = thousandths(commission.value) > 0;
    find('commissionAccountBox').hidden = !hasCommission;
    commissionAccount.required = hasCommission;
    find('commissionNet').textContent = money(Math.max(0, thousandths(total.value) - thousandths(commission.value)) / 1000);
  }

  /** The posting rules have what each platform keeps. */
  function fillCommission() {
    if (!commission) return;
    const rule = data.commissions[$('#cash_account_id').val()];
    if (!isCommissionTyped) {
      const amount = !rule ? 0 : rule.type === 'percentage' ? (thousandths(total.value) * rule.value) / 100 : thousandths(rule.value);
      commission.value = amount ? (Math.round(amount) / 1000).toFixed(3) : '';
    }
    showCommission();
  }

  if (commission) {
    $('#cash_account_id').on('change', () => {
      isCommissionTyped = false;
      $(commissionAccount).val(data.commissions[$('#cash_account_id').val()]?.account_id ?? '').trigger('change.select2');
      fillCommission();
    });
    commission.addEventListener('input', () => {
      isCommissionTyped = true;
      showCommission();
    });
  }

  function showFacts(party) {
    find('partyFacts').hidden = !party;
    find('partyFacts').querySelectorAll('[data-fact]').forEach(fact => {
      const value = party?.[fact.dataset.fact];
      fact.hidden = value === null || value === undefined;
      fact.querySelector('strong').textContent = fact.hidden ? '' : money(value);
    });
    total.max = party && isRefund() ? party.refundable : party && isOfInvoice() ? party.balance : '';
    if (!total.max) total.removeAttribute('max');
  }

  function showError(message) {
    find('partyError').hidden = !message;
    find('partyError').textContent = message || '';
  }

  /** isFirst: the page opened with these amounts, so they are kept. */
  async function load(isFirst) {
    request?.abort();
    showParty();
    showError('');
    documents = [];
    let party = null;
    const id = $(`#party_${partyType()}`).val();

    if (id) {
      const current = (request = new AbortController());
      find('partyLoading').hidden = false;
      try {
        const query = new URLSearchParams({ entity_id: data.entityId, party_type: partyType(), party_id: id });
        const response = await fetch(`${data.partyUrl}?${query}`, { headers: { Accept: 'application/json' }, signal: current.signal });
        if (!response.ok) throw new Error(response.status);
        party = await response.json();
      } catch (error) {
        if (error.name === 'AbortError') return;
        showError(data.texts.failed);
      }
      find('partyLoading').hidden = true;
      if (party) documents = party.documents;
      if (party && isOfInvoice()) find('party_name').value = party.party_name;
      if (party && !(isFirst && data.keepCostCenter)) $('#voucher_cost_center').val(party.cost_center_id ?? '').trigger('change.select2');
    }

    showDocuments();
    showFacts(party);
    fillAccounts(party?.account_id, party?.balance < 0);

    if (isFirst && data.lines.length) {
      const inputs = amounts();
      data.lines.forEach(line => {
        const index = documents.findIndex(own => own.number === (line.document || ''));
        const input = inputs[index < 0 && !isOfInvoice() ? inputs.length - 1 : index];
        // The invoice was paid by another voucher since then
        if (!input) return;
        input.value = ((thousandths(input.value) + thousandths(line.amount)) / 1000).toFixed(3);
      });
      amounts().forEach(input => Number(input.value) || (input.value = ''));
      sum();
    } else {
      spread();
    }
    if (isFirst) showCommission();
  }

  // Looks like the other lists of the form, which resources/assets/vendor/libs/select2/select2.js makes
  const isArabic = document.documentElement.lang === 'ar';
  const search = (id, url, minimum, placeholder) => $(id).select2({
    theme: 'bootstrap-5',
    dir: document.documentElement.dir || 'ltr',
    language: {
      inputTooShort: () => (isArabic ? 'اكتب حرفين على الأقل' : 'Type at least two letters'),
      noResults: () => (isArabic ? 'لا توجد نتائج' : 'No results found'),
      searching: () => (isArabic ? 'جاري البحث...' : 'Searching...'),
      errorLoading: () => (isArabic ? 'تعذر تحميل النتائج' : 'The results could not be loaded')
    },
    width: '100%',
    allowClear: true,
    dropdownParent: $(id).parent(),
    placeholder,
    minimumInputLength: minimum,
    ajax: {
      url,
      delay: 300,
      data: params => ({ q: params.term, entity_id: data.entityId }),
      // select2 4.1.0 fails on results without an id of their own in the list
      processResults: result => ({ results: result.results.map(row => ({ ...row, _resultId: `${id.slice(1)}-${row.id}` })) })
    }
  });
  search('#party_student', data.studentsUrl, 2, data.texts.student);
  if (data.invoicesUrl) search('#party_customer', data.invoicesUrl, 0, data.texts.invoice);

  total.addEventListener('input', () => {
    spread();
    fillCommission();
  });
  rows.addEventListener('input', () => {
    sum();
    fillCommission();
  });
  $('#party_type').on('change', () => {
    // The account of one party is not the account of another
    account.value = '';
    data.accountId = null;
    load(false);
  });
  $('#party_student, #party_supplier, #party_customer').on('change', () => load(false));
  form.addEventListener('submit', () => {
    form.querySelector('[type="submit"]').disabled = true;
  });

  load(true);
});

/* Copyright (C) 2026 iLLixM
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
'use strict';
const fs = require('fs');
const vm = require('vm');
let passed = 0;
function check(value, label) { if (!value) { throw new Error(label); } passed++; }
class Element {
  constructor(value = '') { this.value = value; this.disabled = false; this.hidden = false; this.attrs = {}; this.listeners = {}; this.children = []; }
  addEventListener(name, fn) { this.listeners[name] = fn; }
  setAttribute(name, value) { this.attrs[name] = value; }
  removeAttribute(name) { delete this.attrs[name]; }
  getAttribute(name) { return this.attrs[name] || null; }
  appendChild(child) { child.parent = this; this.children.push(child); }
  remove() { this.parent.children = this.parent.children.filter((child) => child !== this); }
  focus() { this.focused = true; }
}
const source = fs.readFileSync(__dirname + '/../../js/subscription.js', 'utf8');
function fixture(readyState, disabled = false) {
  const form = new Element();
  const button = new Element('book');
  const status = new Element();
  const documentListeners = {};
  const windowListeners = {};
  const elements = {'msm-confirm-form': form, 'msm-final-submit': button, 'msm-submit-status': status};
  button.disabled = disabled;
  status.hidden = true;
  const document = {
    readyState,
    activeElement: button,
    getElementById: (id) => document.readyState === 'loading' ? null : elements[id],
    createElement: () => new Element(),
    addEventListener: (name, handler, options) => { documentListeners[name] = {handler, options}; }
  };
  vm.runInNewContext(source, {
    document,
    window: {addEventListener: (name, handler) => { windowListeners[name] = handler; }}
  });
  return {
    form, button, status,
    ready() {
      document.readyState = 'interactive';
      const listener = documentListeners.DOMContentLoaded;
      if (listener) {
        if (listener.options && listener.options.once) { delete documentListeners.DOMContentLoaded; }
        listener.handler();
      }
    },
    submit(submitter) {
      let prevented = false;
      form.listeners.submit({submitter, preventDefault: () => { prevented = true; }});
      return prevented;
    },
    pageshow() { windowListeners.pageshow(); }
  };
}

for (const readyState of ['loading', 'interactive', 'complete']) {
  const page = fixture(readyState);
  const {form, button, status} = page;
  if (readyState === 'loading') {
    check(!form.listeners.submit, 'header script waits for its form');
    page.ready();
    const handler = form.listeners.submit;
    page.ready();
    check(form.listeners.submit === handler, 'DOM readiness initializes once');
  }
  const edit = new Element('edit');
  check(typeof form.listeners.submit === 'function', 'handler installed for ' + readyState);
  check(!page.submit(edit) && !page.submit(null) && !page.submit(new Element('book'))
    && status.hidden && !form.children.length && !form.getAttribute('aria-busy'), 'only the actual final submitter starts the loader');
  check(!page.submit(button) && form.getAttribute('aria-busy') === 'true'
    && button.disabled && !status.hidden && status.focused, 'booking starts loader and moves focus');
  check(page.submit(button) && page.submit(edit) && page.submit(null), 'all submits blocked while busy');
  check(form.children.length === 1 && form.children[0].name === 'action'
    && form.children[0].value === 'book' && form.children[0].attrs['data-msm-action'] === '1', 'exactly one loader-owned booking action');
  page.pageshow();
  page.pageshow();
  check(!button.disabled && status.hidden && !status.getAttribute('tabindex')
    && !form.getAttribute('aria-busy') && !form.children.length && !page.submit(edit), 'pageshow resets loader-owned state and edit remains usable');
}

const blocked = fixture('complete', true);
blocked.pageshow();
check(blocked.button.disabled && blocked.status.hidden && blocked.submit(blocked.button)
  && !blocked.form.children.length, 'pageshow and submit preserve original server-disabled state');
check(!blocked.submit(new Element('edit')), 'edit remains usable with a disabled booking button');
console.log(passed + ' loading indicator assertions passed (synthetic DOM; no browser).');

function resultsFixture(detailsCount, labels = true, readyState = 'complete') {
  const button = new Element();
  const table = new Element();
  const details = Array.from({length: detailsCount}, () => new Element());
  button.hidden = true;
  button.textContent = 'Hide details';
  button.setAttribute('aria-expanded', 'true');
  if (labels) {
    button.setAttribute('data-show', 'Show details');
    button.setAttribute('data-hide', 'Hide details');
  }
  table.querySelectorAll = (selector) => {
    check(selector === '[data-msm-result-detail]', 'only technical details are selected');
    return details;
  };
  const handlers = {};
  vm.runInNewContext(source, {
    document: {
      readyState,
      getElementById: (id) => ({'msm-result-toggle': button, 'msm-booking-results': table}[id]),
      addEventListener: (name, fn) => { handlers[name] = fn; }
    }
  });
  return {button, details, handlers};
}

const results = resultsFixture(2, true, 'loading');
check(results.button.hidden && results.details.every((detail) => !detail.hidden), 'server markup stays accessible before initialization');
results.handlers.DOMContentLoaded();
check(!results.button.hidden && results.details.every((detail) => detail.hidden)
  && results.button.getAttribute('aria-expanded') === 'false' && results.button.textContent === 'Show details', 'one collapsed toggle after initialization');
results.button.listeners.click();
check(results.details.every((detail) => !detail.hidden) && results.button.getAttribute('aria-expanded') === 'true'
  && results.button.textContent === 'Hide details', 'all technical details revealed together');
results.button.listeners.click();
check(results.details.every((detail) => detail.hidden) && results.button.getAttribute('aria-expanded') === 'false'
  && results.button.textContent === 'Show details', 'all technical details collapsed together');
const noLabels = resultsFixture(2, false);
check(noLabels.button.hidden && noLabels.details.every((detail) => !detail.hidden), 'incomplete controls leave fallback content visible');
check(resultsFixture(0).button.hidden, 'no dead control when there are no technical details');
console.log(passed + ' total loading and result-toggle assertions passed (synthetic DOM; no browser).');

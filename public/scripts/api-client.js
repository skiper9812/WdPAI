(() => {
  'use strict';

  const FEEDBACK_TYPES = new Set(['success', 'error', 'warning', 'info']);
  const URL_ATTRS = new Set(['href', 'src', 'action', 'formaction', 'poster', 'xlink:href', 'data']);
  const BLOCKED_ATTRS = new Set(['srcdoc', 'style', 'srcset']);

  class PortalApiError extends Error {
    constructor(message, { status = 0, code = 'request_failed', fields = {}, payload = null } = {}) {
      super(message);
      this.name = 'PortalApiError';
      this.status = status;
      this.code = code;
      this.fields = fields && typeof fields === 'object' ? fields : {};
      this.payload = payload;
    }
  }

  const getCsrfToken = () => {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? (meta.getAttribute('content') || '') : '';
  };

  const isAbortError = (error) => Boolean(error && error.name === 'AbortError');

  const isPlainObject = (value) => {
    if (value === null || typeof value !== 'object') {
      return false;
    }
    const proto = Object.getPrototypeOf(value);
    if (proto === null || proto === Object.prototype) {
      return true;
    }
    return Object.prototype.toString.call(value) === '[object Object]'
      && Object.getPrototypeOf(proto) === null;
  };

  const hasHeader = (headers, targetName) => {
    const lower = targetName.toLowerCase();
    return Object.keys(headers).some((key) => key.toLowerCase() === lower);
  };

  const deleteHeaderCaseInsensitive = (headers, targetName) => {
    const lower = targetName.toLowerCase();
    Object.keys(headers).forEach((key) => {
      if (key.toLowerCase() === lower) {
        delete headers[key];
      }
    });
  };

  const isSameOriginUrl = (targetUrl) => {
    if (typeof targetUrl !== 'string') {
      return false;
    }
    const trimmed = targetUrl.trim();
    if (trimmed === '' || /[\u0000-\u001F\u007F\\]/.test(trimmed)) {
      return false;
    }
    if (trimmed.startsWith('/')) {
      return !trimmed.startsWith('//');
    }
    if (
      typeof window !== 'undefined'
      && window.location
      && typeof window.location.origin === 'string'
      && window.location.origin !== 'null'
    ) {
      try {
        return new URL(trimmed, window.location.origin).origin === window.location.origin;
      } catch {
        return false;
      }
    }
    return false;
  };

  const buildUrl = (url, query) => {
    if (!query) {
      return url;
    }

    let params;
    if (query instanceof URLSearchParams) {
      params = new URLSearchParams(query.toString());
    } else if (typeof query === 'object') {
      params = new URLSearchParams();
      Object.entries(query).forEach(([key, value]) => {
        if (value === null || value === undefined || value === '') {
          return;
        }
        params.set(key, String(value));
      });
    } else {
      return url;
    }

    const qs = params.toString();
    if (qs === '') {
      return url;
    }

    const separator = url.includes('?') ? '&' : '?';
    return `${url}${separator}${qs}`;
  };

  const normalizeFieldErrors = (rawFields) => {
    if (!isPlainObject(rawFields)) {
      return {};
    }

    const result = {};
    Object.entries(rawFields).forEach(([key, value]) => {
      if (typeof value === 'string' && value.trim() !== '') {
        result[key] = value;
      }
    });
    return result;
  };

  const request = async (url, options = {}) => {
    const {
      method: rawMethod = 'GET',
      query = null,
      body: rawBody,
      headers: customHeaders = {},
      signal,
      csrfToken: customCsrfToken,
      fallbackMessages = {},
    } = options;

    const method = String(rawMethod).toUpperCase();
    const targetUrl = buildUrl(url, query);
    const headers = {
      Accept: 'application/json',
      ...customHeaders,
    };

    if (method !== 'GET' && method !== 'HEAD' && isSameOriginUrl(targetUrl)) {
      deleteHeaderCaseInsensitive(headers, 'X-CSRF-Token');
      headers['X-CSRF-Token'] = typeof customCsrfToken === 'string' ? customCsrfToken : getCsrfToken();
    }

    let body = rawBody;
    if (body !== undefined && body !== null) {
      if (isPlainObject(body) || Array.isArray(body)) {
        if (!hasHeader(headers, 'Content-Type')) {
          headers['Content-Type'] = 'application/json';
        }
        body = JSON.stringify(body);
      }
    }

    const fetchOptions = {
      method,
      credentials: 'same-origin',
      headers,
    };

    if (signal) {
      fetchOptions.signal = signal;
    }

    if (body !== undefined && body !== null && method !== 'GET' && method !== 'HEAD') {
      fetchOptions.body = body;
    }

    let response;
    try {
      response = await fetch(targetUrl, fetchOptions);
    } catch (err) {
      if (isAbortError(err)) {
        throw err;
      }

      const networkMsg = fallbackMessages.network || fallbackMessages.generic || '';
      throw new PortalApiError(networkMsg, {
        status: 0,
        code: 'network_error',
      });
    }

    if (response.status === 204 || response.status === 205) {
      return { ok: true, status: response.status, data: null, meta: null };
    }

    let payload = null;
    if (method !== 'HEAD') {
      try {
        payload = await response.json();
      } catch (err) {
        if (isAbortError(err) || (signal && signal.aborted)) {
          throw err;
        }
        payload = null;
      }
    }

    if (!response.ok) {
      const apiError = payload && isPlainObject(payload.error) ? payload.error : null;
      const errorCode = apiError && typeof apiError.code === 'string' && apiError.code !== ''
        ? apiError.code
        : (response.status === 401 ? 'unauthenticated' : 'request_failed');

      let errorMessage = '';
      if (apiError && typeof apiError.message === 'string' && apiError.message.trim() !== '') {
        errorMessage = apiError.message;
      } else if (response.status === 401 && fallbackMessages.unauthenticated) {
        errorMessage = fallbackMessages.unauthenticated;
      } else if (fallbackMessages.generic || fallbackMessages.network) {
        errorMessage = fallbackMessages.generic || fallbackMessages.network;
      }

      throw new PortalApiError(errorMessage, {
        status: response.status,
        code: errorCode,
        fields: normalizeFieldErrors(apiError ? apiError.fields : null),
        payload,
      });
    }

    if (method !== 'HEAD' && payload === null) {
      throw new PortalApiError(fallbackMessages.generic || fallbackMessages.network || '', {
        status: response.status,
        code: 'invalid_response',
        payload: null,
      });
    }

    const hasData = payload !== null && typeof payload === 'object' && Object.prototype.hasOwnProperty.call(payload, 'data');
    const hasMeta = payload !== null && typeof payload === 'object' && Object.prototype.hasOwnProperty.call(payload, 'meta');

    return {
      ok: true,
      status: response.status,
      data: hasData ? payload.data : null,
      meta: hasMeta ? payload.meta : null,
    };
  };

  const get = (url, options = {}) => request(url, { ...options, method: 'GET' });
  const post = (url, body, options = {}) => request(url, { ...options, method: 'POST', body });
  const patch = (url, body, options = {}) => request(url, { ...options, method: 'PATCH', body });
  const del = (url, options = {}) => request(url, { ...options, method: 'DELETE' });

  const createRequestChannel = () => {
    let controller = null;

    return {
      nextSignal() {
        if (controller) {
          controller.abort();
        }
        controller = new AbortController();
        return controller.signal;
      },
      abort() {
        if (controller) {
          controller.abort();
          controller = null;
        }
      },
      isCurrent(signal) {
        return Boolean(controller && controller.signal === signal);
      },
    };
  };

  const isSafeImageUrl = (rawValue) => {
    if (typeof rawValue !== 'string') {
      return false;
    }
    if (/[\u0000-\u001F\u007F\\]/.test(rawValue)) {
      return false;
    }
    const trimmed = rawValue.trim();
    if (trimmed === '' || !trimmed.startsWith('/') || trimmed.startsWith('//')) {
      return false;
    }
    return !/(?:^|\/)\.\.(?:\/|\?|#|$)/.test(trimmed);
  };

  const resolveSafeImageUrl = (rawValue, fallback = '') => (
    isSafeImageUrl(rawValue) ? rawValue.trim() : fallback
  );

  const isSafeUrlAttrValue = (rawValue) => {
    const raw = String(rawValue);
    if (/[\u0000-\u001F\u007F\\]/.test(raw)) {
      return false;
    }
    const trimmed = raw.trim();
    if (trimmed === '') {
      return false;
    }
    if (trimmed.startsWith('/')) {
      return !trimmed.startsWith('//') && !trimmed.startsWith('/\\');
    }
    if (trimmed.startsWith('#') || trimmed.startsWith('?')) {
      return true;
    }
    const lower = trimmed.toLowerCase();
    return lower.startsWith('https://')
      || lower.startsWith('http://')
      || lower.startsWith('mailto:')
      || lower.startsWith('tel:');
  };

  const appendChildSafe = (parent, child) => {
    if (child === null || child === undefined || child === false) {
      return;
    }

    if (Array.isArray(child)) {
      child.forEach((nested) => appendChildSafe(parent, nested));
      return;
    }

    if (child instanceof Node) {
      parent.appendChild(child);
      return;
    }

    parent.appendChild(document.createTextNode(String(child)));
  };

  const el = (tagName, options = {}, ...children) => {
    const node = document.createElement(tagName);
    const opts = options && typeof options === 'object' ? options : {};

    if (typeof opts.className === 'string' && opts.className !== '') {
      node.className = opts.className;
    }
    if (typeof opts.id === 'string' && opts.id !== '') {
      node.id = opts.id;
    }
    if (typeof opts.type === 'string' && opts.type !== '') {
      node.type = opts.type;
    }
    if (typeof opts.disabled === 'boolean') {
      node.disabled = opts.disabled;
    }
    if (opts.text !== undefined && opts.text !== null) {
      node.textContent = String(opts.text);
    }

    if (opts.dataset && typeof opts.dataset === 'object') {
      Object.entries(opts.dataset).forEach(([key, value]) => {
        if (value !== undefined && value !== null) {
          node.dataset[key] = String(value);
        }
      });
    }

    if (opts.attrs && typeof opts.attrs === 'object') {
      Object.entries(opts.attrs).forEach(([name, value]) => {
        if (value === undefined || value === null || value === false) {
          return;
        }
        const lowerName = String(name).toLowerCase();
        if (lowerName.startsWith('on') || BLOCKED_ATTRS.has(lowerName)) {
          return;
        }
        const strValue = value === true ? '' : String(value);
        if (URL_ATTRS.has(lowerName)) {
          if (!isSafeUrlAttrValue(strValue)) {
            return;
          }
          node.setAttribute(name, strValue.trim());
          return;
        }
        node.setAttribute(name, strValue);
      });
    }

    if (opts.on && typeof opts.on === 'object') {
      Object.entries(opts.on).forEach(([eventName, handler]) => {
        if (typeof handler === 'function') {
          node.addEventListener(eventName, handler);
        }
      });
    }

    children.forEach((child) => appendChildSafe(node, child));

    return node;
  };

  const replaceChildren = (container, nodes) => {
    if (!container) {
      return;
    }

    if (nodes === null || nodes === undefined) {
      container.replaceChildren();
      return;
    }

    if (nodes instanceof Node) {
      container.replaceChildren(nodes);
      return;
    }

    const fragment = document.createDocumentFragment();
    if (Array.isArray(nodes)) {
      nodes.forEach((item) => appendChildSafe(fragment, item));
    } else {
      appendChildSafe(fragment, nodes);
    }
    container.replaceChildren(fragment);
  };

  const setBusy = (targets, isBusy, indicator = null, label = '') => {
    const busyValue = isBusy ? 'true' : 'false';
    const elements = Array.isArray(targets) ? targets : [targets];

    elements.forEach((element) => {
      if (element && typeof element.setAttribute === 'function') {
        element.setAttribute('aria-busy', busyValue);
      }
    });

    if (indicator) {
      if (isBusy && label) {
        indicator.textContent = String(label);
        indicator.hidden = false;
      } else {
        indicator.hidden = true;
        indicator.textContent = '';
      }
    }
  };

  const showFeedback = (element, type, message, options = {}) => {
    if (!element) {
      return;
    }

    const text = String(message ?? '').trim();
    if (text === '') {
      clearFeedback(element);
      return;
    }

    const normalizedType = FEEDBACK_TYPES.has(String(type).toLowerCase())
      ? String(type).toLowerCase()
      : 'info';
    const baseClass = typeof options.baseClass === 'string' && options.baseClass.trim() !== ''
      ? options.baseClass.trim()
      : 'ui-flash';
    const isError = normalizedType === 'error';

    element.hidden = false;
    element.className = `${baseClass} ${baseClass}--${normalizedType}`;
    element.setAttribute('role', isError ? 'alert' : 'status');
    element.setAttribute('aria-live', isError ? 'assertive' : 'polite');
    element.setAttribute('aria-atomic', 'true');
    element.textContent = text;
  };

  const clearFeedback = (element) => {
    if (!element) {
      return;
    }

    element.hidden = true;
    element.textContent = '';
  };

  const readJsonDataset = (element, key, fallback = null) => {
    if (!element || !element.dataset) {
      return fallback;
    }

    const raw = element.dataset[key];
    if (typeof raw !== 'string' || raw.trim() === '') {
      return fallback;
    }

    try {
      return JSON.parse(raw);
    } catch {
      return fallback;
    }
  };

  const formatTemplate = (template, params = {}) => {
    const source = String(template ?? '');
    if (!params || typeof params !== 'object') {
      return source;
    }

    return source.replace(/:([a-zA-Z_][a-zA-Z0-9_]*)/g, (match, key) => {
      if (Object.prototype.hasOwnProperty.call(params, key) && params[key] !== undefined && params[key] !== null) {
        return String(params[key]);
      }
      return match;
    });
  };

  window.PortalApi = Object.freeze({
    PortalApiError,
    getCsrfToken,
    isAbortError,
    buildUrl,
    request,
    get,
    post,
    patch,
    delete: del,
    del,
    createRequestChannel,
    el,
    replaceChildren,
    setBusy,
    showFeedback,
    clearFeedback,
    readJsonDataset,
    formatTemplate,
    isSafeImageUrl,
    resolveSafeImageUrl,
  });
})();

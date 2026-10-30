/**
 * Kitgenix Image Optimizer – side-by-side compression preview.
 *
 * Drives the "Compare Compression" modal on the attachment edit screen:
 * requests a preview per compression level (cached once generated), shows
 * it next to the current file with synced zoom/scroll, and lets the user
 * optimize with the chosen level. Open/close is handled by the shared
 * kitgenix-admin-components.js modal controller.
 */
(function ($) {
  'use strict';

  var MODAL_ID = 'kitgenix-compression-preview-modal';

  function cfg() {
    return window.kitgenixCompressionPreview || {};
  }

  function i18n(key, fallback) {
    var c = cfg();
    return (c.i18n && c.i18n[key]) ? String(c.i18n[key]) : fallback;
  }

  /** Minimal sprintf for %s and %1$s-style placeholders (plus %% escapes). */
  function format(str) {
    var args = Array.prototype.slice.call(arguments, 1);
    var next = 0;
    return String(str).replace(/%(?:(\d+)\$)?s|%%/g, function (match, pos) {
      if (match === '%%') return '%';
      var value = pos ? args[parseInt(pos, 10) - 1] : args[next++];
      return value === undefined ? '' : String(value);
    });
  }

  function init() {
    var modal = document.getElementById(MODAL_ID);
    if (!modal) return;

    var attachmentId = modal.getAttribute('data-attachment-id');
    var defaultLevel = modal.getAttribute('data-default-level') || 'normal';
    var levelButtons = modal.querySelectorAll('.kitgenix-compression-preview__level');
    var zoomButtons = modal.querySelectorAll('[data-zoom]');
    var viewports = modal.querySelectorAll('[data-role="viewport"]');
    var previewImg = modal.querySelector('[data-role="preview-img"]');
    var previewLabel = modal.querySelector('[data-role="preview-label"]');
    var previewMeta = modal.querySelector('[data-role="preview-meta"]');
    var loading = modal.querySelector('[data-role="loading"]');
    var summary = modal.querySelector('[data-role="summary"]');
    var status = modal.querySelector('[data-role="status"]');
    var applyBtn = modal.querySelector('[data-role="apply"]');
    var isReoptimize = applyBtn && applyBtn.getAttribute('data-reoptimize') === '1';

    var cache = {};
    var pending = {};
    var activeLevel = null;
    var applying = false;

    function levelLabel(level) {
      for (var i = 0; i < levelButtons.length; i++) {
        if (levelButtons[i].getAttribute('data-level') === level) {
          var name = levelButtons[i].querySelector('.kitgenix-compression-preview__level-name');
          // First text node only, so the "Current" badge isn't included.
          return name && name.firstChild ? String(name.firstChild.nodeValue).trim() : level;
        }
      }
      return level;
    }

    function setLevelResult(level, text, isGood) {
      for (var i = 0; i < levelButtons.length; i++) {
        if (levelButtons[i].getAttribute('data-level') !== level) continue;
        var el = levelButtons[i].querySelector('[data-role="level-result"]');
        if (!el) return;
        el.textContent = text;
        el.classList.toggle('is-good', !!isGood);
      }
    }

    function setLoading(on) {
      if (loading) loading.hidden = !on;
      if (on && previewImg) previewImg.hidden = true;
    }

    function updateApply() {
      if (!applyBtn || applying) return;
      var data = activeLevel ? cache[activeLevel] : null;
      var label = levelLabel(activeLevel);
      applyBtn.textContent = format(i18n(isReoptimize ? 'reoptimizeWith' : 'optimizeWith', 'Optimize with %s'), label);
      applyBtn.disabled = !data || data.kept_original;
    }

    function render(level) {
      var data = cache[level];
      if (!data || level !== activeLevel) return;

      setLoading(false);
      previewLabel.textContent = data.label;

      var meta;
      if (data.kept_original) {
        meta = format(i18n('noSavings', '%s · not smaller, so the original would be kept'), data.preview_size_formatted);
      } else {
        meta = format(i18n('saves', '%1$s · saves %2$s%% (%3$s)'), data.preview_size_formatted, data.savings_percent, data.savings_formatted);
      }
      if (data.width && data.height) {
        meta += ' · ' + data.width + '×' + data.height;
      }
      previewMeta.textContent = meta;
      previewMeta.classList.toggle('is-good', !data.kept_original);

      summary.textContent = data.kept_original
        ? format(i18n('summaryNoSaving', '%s would not make this image smaller, so the current file would be kept unchanged.'), data.label)
        : format(
            i18n('summary', '%1$s: %2$s → %3$s, a %4$s%% reduction for the main image.'),
            data.label,
            data.original_size_formatted,
            data.preview_size_formatted,
            data.savings_percent
          );

      previewImg.alt = data.label;
      previewImg.onload = function () { syncScroll(viewports[0]); };
      previewImg.src = data.url;
      previewImg.hidden = false;

      updateApply();
    }

    function showError(level, message) {
      if (level !== activeLevel) return;
      setLoading(false);
      previewMeta.textContent = '';
      previewMeta.classList.remove('is-good');
      summary.textContent = message || i18n('failed', 'Could not generate a preview.');
      updateApply();
    }

    function load(level) {
      if (cache[level]) {
        render(level);
        return;
      }
      setLoading(true);
      previewLabel.textContent = levelLabel(level);
      previewMeta.textContent = '';
      summary.textContent = '';
      updateApply();

      if (pending[level]) return;
      pending[level] = true;

      $.post(cfg().ajaxUrl, {
        action: 'kitgenix_image_optimizer_preview_compression',
        attachment_id: attachmentId,
        compression_level: level,
        nonce: cfg().nonce
      }).done(function (r) {
        if (r && r.success && r.data) {
          cache[level] = r.data;
          setLevelResult(
            level,
            r.data.kept_original ? i18n('noSavingShort', 'No saving') : r.data.preview_size_formatted + ' · −' + r.data.savings_percent + '%',
            !r.data.kept_original
          );
          render(level);
        } else {
          showError(level, r && r.data && r.data.message);
        }
      }).fail(function (xhr) {
        var msg = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
        showError(level, msg);
      }).always(function () {
        delete pending[level];
      });
    }

    function selectLevel(level) {
      activeLevel = level;
      for (var i = 0; i < levelButtons.length; i++) {
        var on = levelButtons[i].getAttribute('data-level') === level;
        levelButtons[i].setAttribute('aria-checked', on ? 'true' : 'false');
        levelButtons[i].classList.toggle('is-selected', on);
        levelButtons[i].tabIndex = on ? 0 : -1;
      }
      load(level);
    }

    // --- Zoom + synced scrolling -------------------------------------------

    var syncing = false;

    // Scroll positions are synced proportionally, so panes stay aligned even
    // when the preview was resized to smaller dimensions than the original.
    function syncScroll(source) {
      if (syncing || !source) return;
      syncing = true;
      var maxX = source.scrollWidth - source.clientWidth;
      var maxY = source.scrollHeight - source.clientHeight;
      var rx = maxX > 0 ? source.scrollLeft / maxX : 0;
      var ry = maxY > 0 ? source.scrollTop / maxY : 0;
      for (var i = 0; i < viewports.length; i++) {
        var vp = viewports[i];
        if (vp === source) continue;
        vp.scrollLeft = rx * (vp.scrollWidth - vp.clientWidth);
        vp.scrollTop = ry * (vp.scrollHeight - vp.clientHeight);
      }
      // Release on the next frame so the scroll events we just caused are ignored.
      window.requestAnimationFrame(function () { syncing = false; });
    }

    for (var v = 0; v < viewports.length; v++) {
      viewports[v].addEventListener('scroll', function (e) { syncScroll(e.currentTarget); }, { passive: true });
    }

    function setZoom(mode) {
      modal.classList.toggle('is-actual-size', mode === 'actual');
      for (var i = 0; i < zoomButtons.length; i++) {
        zoomButtons[i].setAttribute('aria-pressed', zoomButtons[i].getAttribute('data-zoom') === mode ? 'true' : 'false');
      }
      if (mode === 'actual') {
        // Start both panes centred, where detail is usually most interesting.
        var first = viewports[0];
        first.scrollLeft = (first.scrollWidth - first.clientWidth) / 2;
        first.scrollTop = (first.scrollHeight - first.clientHeight) / 2;
        syncScroll(first);
      }
    }

    for (var z = 0; z < zoomButtons.length; z++) {
      zoomButtons[z].addEventListener('click', function (e) {
        setZoom(e.currentTarget.getAttribute('data-zoom'));
      });
    }

    // --- Level picker (radio-group keyboard pattern) -----------------------

    for (var b = 0; b < levelButtons.length; b++) {
      levelButtons[b].addEventListener('click', function (e) {
        selectLevel(e.currentTarget.getAttribute('data-level'));
      });
      levelButtons[b].addEventListener('keydown', function (e) {
        var keys = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 };
        if (!keys[e.key]) return;
        e.preventDefault();
        var list = Array.prototype.slice.call(levelButtons);
        var idx = (list.indexOf(e.currentTarget) + keys[e.key] + list.length) % list.length;
        list[idx].focus();
        selectLevel(list[idx].getAttribute('data-level'));
      });
    }

    // --- Open + apply ------------------------------------------------------

    $(document).on('click', '.kitgenix-attachment-compare', function () {
      if (!activeLevel) {
        var hasDefault = modal.querySelector('.kitgenix-compression-preview__level[data-level="' + defaultLevel + '"]');
        selectLevel(hasDefault ? defaultLevel : levelButtons[0].getAttribute('data-level'));
      }
    });

    if (applyBtn) {
      applyBtn.addEventListener('click', function () {
        if (!activeLevel || applying) return;
        applying = true;
        applyBtn.disabled = true;
        status.classList.remove('is-error');
        status.textContent = i18n('optimizing', 'Optimizing…');

        $.post(cfg().ajaxUrl, {
          action: 'kitgenix_image_optimizer_optimize_single',
          attachment_id: attachmentId,
          compression_level: activeLevel,
          nonce: cfg().nonce
        }).done(function (r) {
          if (r && r.success) {
            status.textContent = i18n('optimized', 'Optimized! Reloading…');
            window.location.reload();
            return;
          }
          fail(r && r.data && r.data.message);
        }).fail(function (xhr) {
          fail(xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message);
        });

        function fail(message) {
          applying = false;
          status.classList.add('is-error');
          status.textContent = message || i18n('optimizeFailed', 'Optimization failed – please retry.');
          updateApply();
        }
      });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
}(jQuery));

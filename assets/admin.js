/* Stale Order Cleaner Admin JS */
(function ($) {
  'use strict';

  var SOC = {
    lastScan: null,

    init: function () {
      this.bindEvents();
    },

    bindEvents: function () {
      $('#soclean-btn-scan').on('click', $.proxy(this.scan, this));
      $('#soclean-btn-delete').on('click', $.proxy(this.deleteOrders, this));
      $('#soclean-btn-export').on('click', $.proxy(this.exportCsv, this));
      $('#soclean-btn-stop').on('click', $.proxy(this.stopRun, this));
      $('input[name="soclean_mode"]').on('change', $.proxy(this.updateDeleteButton, this));
    },

    getFilters: function () {
      var statuses = [];
      $('input[name="soclean_statuses[]"]:checked').each(function () {
        statuses.push($(this).val());
      });
      var ageDays = parseInt($('#soclean-age').val(), 10) || 0;
      return { statuses: statuses, ageDays: ageDays };
    },

    setLoading: function (text) {
      $('#soclean-loading').show();
      $('#soclean-loading-text').text(text || '');
      $('#soclean-btn-scan').prop('disabled', true);
      $('#soclean-btn-delete').prop('disabled', true);
      $('#soclean-btn-export').prop('disabled', true);
    },

    clearLoading: function () {
      $('#soclean-loading').hide();
      $('#soclean-loading-text').text('');
      $('#soclean-btn-scan').prop('disabled', false);
    },

    scan: function () {
      var filters = this.getFilters();
      if (filters.statuses.length === 0) {
        alert(socData.i18n.emptyFilter);
        return;
      }

      this.setLoading('Scanning...');
      $('#soclean-results').hide();
      $('#soclean-order-list').empty();

      $.post(socData.ajaxUrl, {
        action: 'soclean_scan',
        statuses: filters.statuses,
        age_days: filters.ageDays,
        nonce: socData.nonce
      }, $.proxy(this.onScanComplete, this)).fail($.proxy(this.onError, this));
    },

    onScanComplete: function (response) {
      this.clearLoading();

      if (!response.success) {
        this.showError(response.data.message || socData.i18n.error);
        return;
      }

      var data = response.data;
      var $box = $('<div>');

      if (data.total > 0) {
        var filters = this.getFilters();
        $box.addClass('soclean-result-success').text(data.i18n.found);
        this.lastScan = data;
        $('#soclean-btn-delete').data('filters', filters);
        this.updateDeleteButton();
        $('#soclean-btn-export').prop('disabled', false).data('filters', filters);
        this.loadList(1, filters);
      } else {
        this.lastScan = null;
        $box.addClass('soclean-result-empty').text(data.i18n.none);
        $('#soclean-btn-delete').prop('disabled', true);
        $('#soclean-btn-export').prop('disabled', true);
      }

      $('#soclean-results').show();
      $('#soclean-results-table').empty().append($box);
    },

    getMode: function () {
      return $('input[name="soclean_mode"]:checked').val() || 'delete';
    },

    // The button says what it will do for the chosen mode: move to the trash, or delete for good.
    updateDeleteButton: function () {
      var data = this.lastScan;
      if (!data) {
        return;
      }
      var $btn = $('#soclean-btn-delete');
      if (this.getMode() === 'trash') {
        $btn.text(data.i18n.trashLabel).prop('disabled', data.trashable === 0);
      } else {
        $btn.text(data.i18n.deleteLabel).prop('disabled', false);
      }
    },

    loadList: function (page, filters) {
      var self = this;
      var $list = $('#soclean-order-list');
      $list.empty().append($('<p>').text(socData.i18n.loadingList));

      $.post(socData.ajaxUrl, {
        action: 'soclean_list',
        statuses: filters.statuses,
        age_days: filters.ageDays,
        page: page,
        nonce: socData.nonce
      }, function (response) {
        if (!response.success) {
          $list.empty().append($('<div class="soclean-result-error">').text(response.data.message || socData.i18n.error));
          return;
        }
        self.renderList(response.data, filters);
      }).fail(function () {
        $list.empty().append($('<div class="soclean-result-error">').text(socData.i18n.error));
      });
    },

    renderList: function (data, filters) {
      var self = this;
      var i18n = socData.i18n;
      var $list = $('#soclean-order-list').empty();

      if (!data.rows.length) {
        return;
      }

      var $table = $('<table class="widefat striped soclean-table">');
      var $head = $('<tr>');
      [i18n.colOrder, i18n.colDate, i18n.colStatus, i18n.colCustomer, i18n.colTotal].forEach(function (label) {
        $head.append($('<th scope="col">').text(label));
      });
      $table.append($('<thead>').append($head));

      var $body = $('<tbody>');
      data.rows.forEach(function (row) {
        var $tr = $('<tr>');
        var $link = $('<a>').text('#' + row.number);
        if (/^https?:\/\//i.test(row.edit_url || '')) {
          $link.attr('href', row.edit_url);
        }
        $tr.append($('<td>').append($link));
        $tr.append($('<td>').text(row.date));
        $tr.append($('<td>').text(row.status));
        $tr.append($('<td>').text(row.customer || i18n.noCustomer));
        $tr.append($('<td>').text(row.total));
        $body.append($tr);
      });
      $table.append($body);
      $list.append($table);

      if (data.pages > 1) {
        var $nav = $('<div class="soclean-pager">');
        var $prev = $('<button type="button" class="button">').text(i18n.previous).prop('disabled', data.page <= 1);
        var $next = $('<button type="button" class="button">').text(i18n.next).prop('disabled', data.page >= data.pages);
        $prev.on('click', function () { self.loadList(data.page - 1, filters); });
        $next.on('click', function () { self.loadList(data.page + 1, filters); });
        $nav.append($prev).append($('<span class="soclean-pager-label">').text(data.label)).append($next);
        $list.append($nav);
      }
    },

    exportCsv: function () {
      var filters = $('#soclean-btn-export').data('filters');
      if (!filters || filters.statuses.length === 0) {
        return;
      }

      // A plain form POST, so the browser saves the streamed file. The filters are the ones used for the last scan.
      var $form = $('<form method="post" style="display:none">').attr('action', socData.exportUrl);
      $form.append($('<input type="hidden" name="action" value="soclean_export">'));
      $form.append($('<input type="hidden" name="nonce">').val(socData.nonce));
      $form.append($('<input type="hidden" name="age_days">').val(filters.ageDays));
      filters.statuses.forEach(function (status) {
        $form.append($('<input type="hidden" name="statuses[]">').val(status));
      });
      $('body').append($form);
      $form.trigger('submit');
      $form.remove();
    },

    deleteOrders: function () {
      var scan = this.lastScan;
      var mode = this.getMode();
      if (!scan) {
        return;
      }
      if (!confirm(mode === 'trash' ? scan.i18n.confirmTrash : scan.i18n.confirmDelete)) {
        return;
      }

      var filters = $('#soclean-btn-delete').data('filters') || this.getFilters();
      if (filters.statuses.length === 0) {
        alert(socData.i18n.emptyFilter);
        return;
      }

      // One run is many small requests. The server fixes the age line on the first one; the page sends it back,
      // with the running totals, so every batch works on the same set of orders.
      this.run = { mode: mode, filters: filters, cutoff: 0, trashed: 0, deleted: 0, skipped: 0, last: null, stop: false };
      this.setLoading(socData.i18n.deleting);
      $('#soclean-btn-delete, #soclean-btn-scan, #soclean-btn-export').prop('disabled', true);
      $('#soclean-btn-stop').prop('hidden', false).prop('disabled', false);
      this.runBatch();
    },

    runBatch: function () {
      var run = this.run;
      var request = {
        action: 'soclean_delete',
        mode: run.mode,
        statuses: run.filters.statuses,
        age_days: run.filters.ageDays,
        trashed: run.trashed,
        deleted: run.deleted,
        skipped: run.skipped,
        nonce: socData.nonce
      };
      if (run.cutoff) {
        request.cutoff = run.cutoff;
      }
      $.post(socData.ajaxUrl, request, $.proxy(this.onBatchComplete, this)).fail($.proxy(this.onBatchFailed, this));
    },

    onBatchComplete: function (response) {
      var run = this.run;

      if (!response.success) {
        this.endRun();
        this.showError(response.data.message || socData.i18n.error);
        return;
      }

      var data = response.data;
      run.last = data;
      run.cutoff = data.cutoff;
      run.trashed = data.trashed;
      run.deleted = data.deleted;
      run.skipped = data.skipped;

      // Keep the summary cards current after every batch.
      $('#soclean-cards').html(data.cards);

      if (data.done) {
        this.endRun();
        this.showResult(data.i18n.done, data.stalled ? 'soclean-result-error' : 'soclean-result-success');
        return;
      }

      if (run.stop) {
        this.endRun();
        this.showResult(data.i18n.stopped, 'soclean-result-success');
        return;
      }

      this.showResult(data.i18n.progress, 'soclean-result-success');
      this.runBatch();
    },

    // A request failed part-way through. Say what was done and what is left instead of starting over.
    onBatchFailed: function () {
      var last = this.run && this.run.last;
      this.endRun();
      this.showError(last ? socData.i18n.error + ' ' + last.i18n.stopped : socData.i18n.error);
    },

    stopRun: function () {
      if (this.run) {
        this.run.stop = true;
        $('#soclean-btn-stop').prop('disabled', true);
        this.showResult(socData.i18n.stopping, 'soclean-result-success');
      }
    },

    // The run is over (finished, stopped or failed): the old scan no longer describes the store, so a new scan is needed.
    endRun: function () {
      this.clearLoading();
      this.lastScan = null;
      this.run = null;
      $('#soclean-order-list').empty();
      $('#soclean-btn-stop').prop('hidden', true);
      $('#soclean-btn-scan').prop('disabled', false);
      $('#soclean-btn-delete').prop('disabled', true).text(socData.i18n.deleteIdle);
      $('#soclean-btn-export').prop('disabled', true);
    },

    showResult: function (message, cssClass) {
      $('#soclean-results').show();
      $('#soclean-results-table').empty().append($('<div>').addClass(cssClass).text(message));
    },

    showError: function (message) {
      $('#soclean-results').show();
      $('#soclean-results-table').empty().append($('<div class="soclean-result-error">').text(message));
    },

    onError: function () {
      this.clearLoading();
      this.showError(socData.i18n.error);
    },

    refreshCards: function () {
      $.post(socData.ajaxUrl, {
        action: 'soclean_scan',
        statuses: Object.keys(socData.statusLabels || {}),
        age_days: 0,
        nonce: socData.nonce
      }, function (response) {
        if (response.success) {
          // Simple page reload to refresh the card counts.
          // A more elegant approach would update them via AJAX too.
        }
      });
    }
  };

  $(document).ready(function () {
    SOC.init();
  });
})(jQuery);

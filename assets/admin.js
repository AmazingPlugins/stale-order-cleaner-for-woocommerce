/* Stale Order Cleaner Admin JS */
(function ($) {
  'use strict';

  var SOC = {
    lastScan: null,

    init: function () {
      this.bindEvents();
    },

    bindEvents: function () {
      $('#soc-btn-scan').on('click', $.proxy(this.scan, this));
      $('#soc-btn-delete').on('click', $.proxy(this.deleteOrders, this));
      $('#soc-btn-export').on('click', $.proxy(this.exportCsv, this));
      $('input[name="soc_mode"]').on('change', $.proxy(this.updateDeleteButton, this));
    },

    getFilters: function () {
      var statuses = [];
      $('input[name="soc_statuses[]"]:checked').each(function () {
        statuses.push($(this).val());
      });
      var ageDays = parseInt($('#soc-age').val(), 10) || 0;
      return { statuses: statuses, ageDays: ageDays };
    },

    setLoading: function (text) {
      $('#soc-loading').show();
      $('#soc-loading-text').text(text || '');
      $('#soc-btn-scan').prop('disabled', true);
      $('#soc-btn-delete').prop('disabled', true);
      $('#soc-btn-export').prop('disabled', true);
    },

    clearLoading: function () {
      $('#soc-loading').hide();
      $('#soc-loading-text').text('');
      $('#soc-btn-scan').prop('disabled', false);
    },

    scan: function () {
      var filters = this.getFilters();
      if (filters.statuses.length === 0) {
        alert(socData.i18n.emptyFilter);
        return;
      }

      this.setLoading('Scanning...');
      $('#soc-results').hide();
      $('#soc-order-list').empty();

      $.post(socData.ajaxUrl, {
        action: 'soc_scan',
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
        $box.addClass('soc-result-success').text(data.i18n.found);
        this.lastScan = data;
        $('#soc-btn-delete').data('filters', filters);
        this.updateDeleteButton();
        $('#soc-btn-export').prop('disabled', false).data('filters', filters);
        this.loadList(1, filters);
      } else {
        this.lastScan = null;
        $box.addClass('soc-result-empty').text(data.i18n.none);
        $('#soc-btn-delete').prop('disabled', true);
        $('#soc-btn-export').prop('disabled', true);
      }

      $('#soc-results').show();
      $('#soc-results-table').empty().append($box);
    },

    getMode: function () {
      return $('input[name="soc_mode"]:checked').val() || 'delete';
    },

    // The button says what it will do for the chosen mode: move to the trash, or delete for good.
    updateDeleteButton: function () {
      var data = this.lastScan;
      if (!data) {
        return;
      }
      var $btn = $('#soc-btn-delete');
      if (this.getMode() === 'trash') {
        $btn.text(data.i18n.trashLabel).prop('disabled', data.trashable === 0);
      } else {
        $btn.text(data.i18n.deleteLabel).prop('disabled', false);
      }
    },

    loadList: function (page, filters) {
      var self = this;
      var $list = $('#soc-order-list');
      $list.empty().append($('<p>').text(socData.i18n.loadingList));

      $.post(socData.ajaxUrl, {
        action: 'soc_list',
        statuses: filters.statuses,
        age_days: filters.ageDays,
        page: page,
        nonce: socData.nonce
      }, function (response) {
        if (!response.success) {
          $list.empty().append($('<div class="soc-result-error">').text(response.data.message || socData.i18n.error));
          return;
        }
        self.renderList(response.data, filters);
      }).fail(function () {
        $list.empty().append($('<div class="soc-result-error">').text(socData.i18n.error));
      });
    },

    renderList: function (data, filters) {
      var self = this;
      var i18n = socData.i18n;
      var $list = $('#soc-order-list').empty();

      if (!data.rows.length) {
        return;
      }

      var $table = $('<table class="widefat striped soc-table">');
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
        var $nav = $('<div class="soc-pager">');
        var $prev = $('<button type="button" class="button">').text(i18n.previous).prop('disabled', data.page <= 1);
        var $next = $('<button type="button" class="button">').text(i18n.next).prop('disabled', data.page >= data.pages);
        $prev.on('click', function () { self.loadList(data.page - 1, filters); });
        $next.on('click', function () { self.loadList(data.page + 1, filters); });
        $nav.append($prev).append($('<span class="soc-pager-label">').text(data.label)).append($next);
        $list.append($nav);
      }
    },

    exportCsv: function () {
      var filters = $('#soc-btn-export').data('filters');
      if (!filters || filters.statuses.length === 0) {
        return;
      }

      // A plain form POST, so the browser saves the streamed file. The filters are the ones used for the last scan.
      var $form = $('<form method="post" style="display:none">').attr('action', socData.exportUrl);
      $form.append($('<input type="hidden" name="action" value="soc_export">'));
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

      var filters = $('#soc-btn-delete').data('filters') || this.getFilters();
      if (filters.statuses.length === 0) {
        alert(socData.i18n.emptyFilter);
        return;
      }

      this.setLoading(socData.i18n.deleting);
      $('#soc-btn-delete').prop('disabled', true);

      $.post(socData.ajaxUrl, {
        action: 'soc_delete',
        mode: mode,
        statuses: filters.statuses,
        age_days: filters.ageDays,
        nonce: socData.nonce
      }, $.proxy(this.onDeleteComplete, this)).fail($.proxy(this.onError, this));
    },

    onDeleteComplete: function (response) {
      this.clearLoading();

      if (!response.success) {
        this.showError(response.data.message || socData.i18n.error);
        return;
      }

      // Show what happened, refresh the summary cards (server-rendered markup), and make the next action need a new scan.
      this.lastScan = null;
      $('#soc-cards').html(response.data.cards);
      $('#soc-order-list').empty();
      $('#soc-results').show();
      $('#soc-results-table').empty().append($('<div class="soc-result-success">').text(response.data.i18n.done));
      $('#soc-btn-delete').prop('disabled', true).text(socData.i18n.deleteIdle);
      $('#soc-btn-export').prop('disabled', true);
    },

    showError: function (message) {
      $('#soc-results').show();
      $('#soc-results-table').empty().append($('<div class="soc-result-error">').text(message));
    },

    onError: function () {
      this.clearLoading();
      this.showError(socData.i18n.error);
    },

    refreshCards: function () {
      $.post(socData.ajaxUrl, {
        action: 'soc_scan',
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

/* Stale Order Cleaner Admin JS */
(function ($) {
  'use strict';

  var SOC = {
    init: function () {
      this.bindEvents();
    },

    bindEvents: function () {
      $('#soc-btn-scan').on('click', $.proxy(this.scan, this));
      $('#soc-btn-delete').on('click', $.proxy(this.deleteOrders, this));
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
      var html = '';

      if (data.total > 0) {
        html += '<div class="soc-result-success">' + data.i18n.found + '</div>';
        $('#soc-btn-delete').prop('disabled', false).data('filters', this.getFilters());
      } else {
        html += '<div class="soc-result-empty">' + data.i18n.none + '</div>';
        $('#soc-btn-delete').prop('disabled', true);
      }

      $('#soc-results').show();
      $('#soc-results-table').html(html);
    },

    deleteOrders: function () {
      if (!confirm(socData.i18n.confirmDelete)) {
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

      // Reload page to refresh card counts after successful deletion
      window.location.reload();
    },

    showError: function (message) {
      var html = '<div class="soc-result-error">' + message + '</div>';
      $('#soc-results').show();
      $('#soc-results-table').html(html);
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

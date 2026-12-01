// IMathAS: course/gradeallq2.php "framed" mode - questions render in one
// sandboxed frame (assess2/qrender.php, see javascript/qrenderhost.js) while
// names, score boxes, rubrics and feedback stay on this main-domain page.
// See gradebook-isolation-plan.md.
//
// Each student row is three layout pieces:
//   [gap h<cnt>: .gaq-head (name)] [slot s<cnt>: question+work+tries] [gap d<cnt>: .gaq-det (scores)]
// gb-scoretools.js was written for one DOM row per student
// (.bigquestionwrap); the functions below that depend on that are replaced
// here with versions that work on the row model and re-send the layout.
// Everything else in gb-scoretools.js (quickgrade, quicksave, rubrics,
// feedback clearing) only touches this page's own inputs and works as is.
var gaqFrame = (function () {
  'use strict';
  var host = null;
  var rows = [];
  var rowBySlot = {};
  var sideBySide = false;

  function init(opts) {
    var data = JSON.parse(document.getElementById('gaq-rows').textContent);
    var container = document.getElementById('qlistwrap');
    host = new QRenderHost({
      container: container,
      rendererUrl: opts.rendererUrl,
      sandboxOrigin: opts.sandboxOrigin,
      mqEnabled: opts.mqEnabled,
      title: _('Student responses'),
      // first row's name header (and its "View" button) is read/tabbed to
      // before the frame, like each later header after the previous scores
      leadChrome: 1,
      onHighlight: function (slotId, part, on) {
        if (!rowBySlot[slotId]) { return; }
        jQuery('#scorebox' + part + ', #ptpos' + part).css('background-color', on ? '#FFC' : '');
      }
    });
    for (var i = 0; i < data.length; i++) {
      var r = data[i];
      var row = {
        cnt: r.cnt,
        slot: 's' + r.cnt,
        head: document.getElementById('gaqh' + r.cnt),
        det: document.getElementById('gaqd' + r.cnt),
        classes: r.classes.split(/\s+/),
        lastchange: r.lastchange,
        groupdup: !!r.groupdup,
        label: _('Response') + ' ' + (i + 1),
        filterHidden: false,
        groupHidden: false
      };
      row.head.appendChild(host.makeViewButton(row.slot, row.label));
      rows.push(row);
      rowBySlot[row.slot] = row;
    }
    relayout();
    for (i = 0; i < data.length; i++) {
      host.render('s' + data[i].cnt, {
        qn: data[i].cnt,
        html: data[i].html,
        jsparams: data[i].jsparams,
        mq: data[i].mq,
        extra: data[i].extra
      });
    }
    bindScoreboxHighlights();
    installOverrides();
  }

  function relayout() {
    var seq = [];
    for (var i = 0; i < rows.length; i++) {
      var row = rows[i];
      if (row.filterHidden || row.groupHidden) { continue; }
      seq.push({ gap: 'h' + row.cnt, el: row.head });
      seq.push({ slot: row.slot, label: row.label, chrome: 'd' + row.cnt });
      seq.push({ gap: 'd' + row.cnt, el: row.det });
    }
    host.setLayout(seq);
  }

  function visibleRows() {
    return rows.filter(function (r) { return !r.filterHidden && !r.groupHidden; });
  }

  // score box hover/focus -> highlight matching answer box in the frame
  function bindScoreboxHighlights() {
    rows.forEach(function (row) {
      jQuery(row.det).find("input[id^='scorebox']").each(function (i, el) {
        var part = el.id.substring(8);
        if (!/^\d+(-\d+)?$/.test(part)) { return; }
        jQuery(el).on('mouseover.qrhl focus.qrhl', function () {
          host.highlight(row.slot, part, true);
        }).on('mouseout.qrhl blur.qrhl', function () {
          host.highlight(row.slot, part, false);
        });
      });
    });
  }

  function installOverrides() {
    window.updatefilters = function () {
      var filters = ['unans', 'zero', 'nonzero', 'perfect', 'fb', 'nowork', 'work', '100'];
      var on = filters.filter(function (f) {
        var el = document.getElementById('filter-' + f);
        return el && el.checked;
      });
      rows.forEach(function (row) {
        row.filterHidden = on.some(function (f) { return row.classes.indexOf('qfilter-' + f) !== -1; });
      });
      var hideNames = document.getElementById('filter-names') && document.getElementById('filter-names').checked;
      jQuery('.gaq-head .headerpane, .gaq-det .person').toggle(!hideNames);
      relayout();
    };

    window.hidegroupdup = function (el) {
      rows.forEach(function (row) { row.groupHidden = el.checked && row.groupdup; });
      jQuery('.gaq-det span.person').toggle(!el.checked);
      jQuery('.gaq-head p.group, .gaq-det span.group').toggle(el.checked);
      relayout();
    };

    function sortRows(cmp) {
      rows.sort(cmp);
      relayout();
    }
    window.sortByLastChange = function () {
      sortRows(function (a, b) { return Date.parse(b.lastchange) - Date.parse(a.lastchange); });
    };
    window.sortByName = function () {
      sortRows(function (a, b) {
        return jQuery(a.head).find('.headerpane').text().localeCompare(jQuery(b.head).find('.headerpane').text());
      });
    };
    window.sortByRand = function () {
      sortRows(function () { return 0.5 - Math.random(); });
    };

    window.allvisfullcred = function () {
      if (confirm(_('Are you SURE you want to give all students full credit?'))) {
        visibleRows().forEach(function (row) { jQuery(row.det).find('.fullcredlink').trigger('click'); });
      }
    };
    window.allmanualfullcred = function () {
      if (confirm(_('Are you SURE you want to give all students full credit on manually-graded parts?'))) {
        visibleRows().forEach(function (row) { jQuery(row.det).find('.fullcredmanuallink').trigger('click'); });
      }
    };
    window.allvisnocred = function () {
      if (confirm(_('Are you SURE you want to give all students zero credit?'))) {
        visibleRows().forEach(function (row) { jQuery(row.det).find('input[name^=ud]').val('0'); });
      }
    };

    // display toggles that act on question content run in the frame
    window.toggleshowallans = function (state) { host.op('showallans', state); };
    window.toggleshowallwork = function (state) { host.op('showallwork', state); };
    window.togglepreviewallfiles = function (state) { host.op('previewallfiles', state); };
    window.sidebysidegrading = function (state) {
      if (typeof state === 'undefined') {
        state = !sideBySide;
      } else if (state === sideBySide) {
        return;
      }
      sideBySide = state;
      // full page width for side-by-side, as in gb-scoretools.js
      var body = jQuery('body');
      if (sideBySide) {
        if (body.hasClass('fw1000')) { body.data('origfw', 'fw1000'); }
        if (body.hasClass('fw1920')) { body.data('origfw', 'fw1920'); }
        body.removeClass('fw1000').removeClass('fw1920');
      } else if (body.data('origfw')) {
        body.addClass(body.data('origfw'));
      }
      host.op('sidebyside', sideBySide);
    };

    // floating scoreboxes, positioned from the frame's reported geometry
    window.toggleScrollingScoreboxState = function (state) {
      host.setFloating(state, function () {
        return rows.map(function (row) { return { slot: row.slot, gap: row.det }; });
      });
    };
    window.updatescoreboxscroll = function () { host.updateFloat(); };
  }

  return { init: init };
})();

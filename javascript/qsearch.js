$(function() {
    $("#search").on('keydown', function(e) {
        if (e.key == 'Enter') {
            doQuestionSearch();
        }
    }).on('input', function (e) {
        $("#searchwrap").toggleClass("hastext", e.currentTarget.value.trim() !== '');
    });
    var lastInputWasKeyboard = false;
    window.addEventListener('keydown',function() { lastInputWasKeyboard = true; });
    window.addEventListener('mousedown',function() { lastInputWasKeyboard = false; });
    $("#addbar button").first().on('focus', function(e) {
        if (lastInputWasKeyboard && !$(this).closest("#addbar").hasClass("nofooterbar")) {
            $(this).closest("#addbar").removeClass("sr-only").removeClass("footerbar").addClass("nofooterbar");
        }
    });
});

$(function() {
    $("#searchbtngrp").on('show.bs.dropdown', function () {
        parseAdvSearch();
    }).on('shown.bs.dropdown', function () {
        var advform = document.getElementById("advsearchform");
        var rect = advform.getBoundingClientRect();
        if (rect.bottom > window.innerHeight) {
            advform.scrollIntoView(false);
        }
    }).on('hide.bs.dropdown', function () {
        if (datePickerDivID) {
            $("#"+datePickerDivID).css('visibility','hidden').css('display','none');
        }
    });
});
function parseAdvSearch() {
    var search = document.getElementById("search").value;
    var matches;
    $("#search-intext-wrap").hide();
    $("#search-notext").prop('checked', false);
    $("#search-notext-wrap").toggle(
        cursearchtype === 'assess' &&
        typeof curaid !== 'undefined' && curaid > 0 &&
        typeof assessver !== 'undefined' && assessver > 1
    );
    if (matches = search.match(/(author|type|id|regex|used|avgtime|mine|intext|unused|notext|private|res|order|lastmod|created|avgscore|isrand|isbroken|wronglib)(:|=)("[^"]+?"|\w+)/g)) {
        var pts;
        for (var i=0;i<matches.length;i++) {
            pts = matches[i].split(/(:|=)/);
            pts[2] = pts[2].replace(/"/g,'');
            if (pts[0] == 'author') {
                $("#search-author").val(pts[2]);
            } else if (pts[0] == 'type') {
                $("#search-type").val(pts[2]);
            } else if (pts[0] == 'id') {
                $("#search-id").val(pts[2]);
            } else if (pts[0] == 'avgtime') {
                var avgt = pts[2].split(/,/);
                $("#search-avgtime-min").val(avgt[0]);
                $("#search-avgtime-max").val(avgt[1]);
            } else if (pts[0] == 'avgscore') {
                var avgs = pts[2].split(/,/);
                $("#search-avgscore-min").val(avgs[0]);
                $("#search-avgscore-max").val(avgs[1]);
            } else if (pts[0] == 'lastmod') {
                var avgt = pts[2].split(/,/);
                $("#search-lastmod-min").val(avgt[0]);
                $("#search-lastmod-max").val(avgt[1]);
            } else if (pts[0] == 'created') {
                var avgt = pts[2].split(/,/);
                $("#search-created-min").val(avgt[0]);
                $("#search-created-max").val(avgt[1]);
            } else if (pts[0] == 'mine') {
                $("#search-mine").prop('checked', pts[2] == 1)
                if (pts[2] == 1) {
                    $("#search-intext-wrap").show();
                }
            } else if (pts[0] == 'unused') {
                $("#search-unused").prop('checked', pts[2] == 1)
            } else if (pts[0] == 'private') {
                $("#search-nopriv").prop('checked', pts[2] == 0);
            } else if (pts[0] == 'public') {
                $("#search-nopub").prop('checked', pts[2] == 0);
            } else if (pts[0] == 'isrand') {
                $("#search-nounrand").prop('checked', pts[2] == 1)
            } else if (pts[0] == 'res') {
                var helps = pts[2].split(/,/);
                for (var j=0; j<helps.length;j++) {
                    $("#search-res-"+helps[j]).prop('checked', true);
                }
            } else if (pts[0] == 'order') {
                $("#search-newest").prop('checked', pts[2] == 'newest');
            } else if (pts[0] == 'isbroken') {
                $("#search-broken").prop('checked', pts[2] == 1);
            } else if (pts[0] == 'wronglib') {
                $("#search-wronglib").prop('checked', pts[2] == 1);
            } else if (pts[0] == 'intext') {
                $("#search-intext").prop('checked', pts[2] == 1);
            } else if (pts[0] == 'notext') {
                $("#search-notext").prop('checked', pts[2] == 1);
            }
        }
    }
    search = search.replace(/(author|type|id|regex|used|avgtime|mine|intext|unused|notext|private|public|res|order|lastmod|created|avgscore|isrand|isbroken|wronglib)(:|=)("[^"]+?"|\w+)/g, '');
    var words = search.split(/\s+/);
    var haswords = [];
    var excwords = [];
    for (var i=0;i<words.length;i++) {
        if (words[i].charAt(0)=='!') {
            excwords.push(words[i].substring(1));
        } else {
            haswords.push(words[i]);
        }
    }
    $("#search-words").val(haswords.join(' '));
    $("#search-exclude").val(excwords.join(' '));
}


function doAdvSearch() {
    var outstr = '';
    outstr += $("#search-words").val() + ' ';
    var exclude = $("#search-exclude").val().trim();
    if (exclude != '') {
        outstr += '!' + exclude.split(/\s+/).join(' !') + ' ';
    }
    var author = $("#search-author").val().trim()
    if (author != '') {
        outstr += 'author:"' + author + '" ';
    }
    var qid = $("#search-id").val().trim()
    if (qid != '') {
        if (qid.match(/^[\d\,\s]+$/)) {
            outstr += 'id:"' + qid + '" ';
        } else if (qid.match(/^[\d]+$/)) {
            outstr += 'id:' + qid + ' ';
        }
    }
    var type = $("#search-type").val();
    if (type != '') {
        outstr += 'type:' + type + ' ';
    }
    var avgtmin = $("#search-avgtime-min").val();
    var avgtmax = $("#search-avgtime-max").val();
    if (avgtmin != '' || avgtmax != '') {
        outstr += 'avgtime:"' + avgtmin + ',' + avgtmax + '" ';
    }
    var avgsmin = $("#search-avgscore-min").val();
    var avgsmax = $("#search-avgscore-max").val();
    if (avgsmin != '' || avgsmax != '') {
        outstr += 'avgscore:"' + avgsmin + ',' + avgsmax + '" ';
    }
    var lastmodmin = $("#search-lastmod-min").val();
    var lastmodmax = $("#search-lastmod-max").val();
    if (lastmodmin != '' || lastmodmax != '') {
        outstr += 'lastmod:"' + lastmodmin + ',' + lastmodmax + '" ';
    }
    if (document.getElementById("search-created-min")) {
        var createdmin = $("#search-created-min").val();
        var createdmax = $("#search-created-max").val();
        if (createdmin != '' || createdmax != '') {
            outstr += 'created:"' + createdmin + ',' + createdmax + '" ';
        }
    }
    if ($("#search-mine").is(':checked')) {
        outstr += 'mine:1 ';
    }
    if ($("#search-intext").is(':checked') && $("#search-mine").is(':checked')) {
        outstr += 'intext:1 ';
    }
    if ($("#search-unused").is(':checked')) {
        outstr += 'unused:1 ';
    }
    if ($("#search-notext").is(':checked') && cursearchtype === 'assess') {
        outstr += 'notext:1 ';
    }
    if ($("#search-newest").is(':checked')) {
        outstr += 'order:newest ';
    }
    if ($("#search-nounrand").is(':checked')) {
        outstr += 'isrand:1 ';
    }
    if ($("#search-nopriv").is(':checked')) {
        outstr += 'private:0 ';
    }
    if ($("#search-nopub").is(':checked')) {
        outstr += 'public:0 ';
    }
    if ($("#search-broken").is(':checked')) {
        outstr += 'isbroken:1 ';
    }
    if ($("#search-wronglib").is(':checked')) {
        outstr += 'wronglib:1 ';
    }
    var helps = [];
    $("input[id^=search-res-]:checked").each(function(i,el) {
        helps.push(el.value);
    });
    if (helps.length>1) {
        outstr += 'res:"'+helps.join(',')+'" ';
    } else if (helps.length==1) {
        outstr += 'res:'+helps.join(',')+' ';
    }

    $("#search").val(outstr.trim());
    $("#advsearchbtn").dropdown('toggle');
    doQuestionSearch();
}
function startQuestionSearch(offset) {
    if ($("#advsearchbtn").attr("aria-expanded") === 'true') {
        doAdvSearch();
    } else {
        doQuestionSearch(offset);
    }
}
var qsearchintransit = false;
function doQuestionSearch(offset) {
    if (qsearchintransit) { return; }
    offset = offset || 0;
    $("#searcherror").hide();
    var search = document.getElementById("search").value;
    if (cursearchtype == 'all' && search.trim()=='') {
        $("#searcherror").text(_('You must provide a search term when searching All Libraries')).show();
        $("#search").focus();
        return;
    }
    $("#searchspinner").show();
    $("#statusmsg").text(_('Searching'));
    qsearchintransit = true;
    $.ajax({
        url: qsearchaddr,
        method: 'POST',
        data: {
            libs: curlibs,
            search: search,
            searchtype: cursearchtype,
            offset: offset
        },
        dataType: 'json'
    }).done(function(msg) {
        displayQuestionList(msg);
        document.getElementById("myTable").focus();
        document.getElementById("fullqsearchwrap").scrollIntoView();
        $("#searchspinner").hide();
        $("#statusmsg").text(_('Done'));
        qsearchintransit = false;
    }).fail(function() {
        $("#searcherror").show();
        $("#searchspinner").hide();
        qsearchintransit = false;
    });
}

function clearSearch() {
    $("#search").val("");
    $("#searchwrap").removeClass("hastext");
    if (cursearchtype !== 'all') {
        doQuestionSearch();
    }
}

function getExistingQuestions(qlist,flattened) {
    for (var i in qlist) {
        if (qlist[i][0]=="text") { continue; }
        if (typeof qlist[i][2] == 'object') {
            getExistingQuestions(qlist[i][2], flattened);
        } else {
            flattened.push(qlist[i][1]);
        }
    }
}
var wronglibicon = '<span class="wronglibicon" title="' + _('Marked as in wrong library') + '">' + 
    '<svg role=img viewBox="0 0 24 24" width="16" height="16" stroke="#f66" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><title>' + _('Marked as in wrong library') + '</title><path d="M18.1 12.1C19.7 9.1 19 5.3 16.4 3.2 13.8 1 10 1 7.5 3.2 4.9 5.4 4.2 9.1 5.7 12.1l6.2 10.6z M9.5 11.5 14.5 6.5 M9.5 6.5 14.5 11.5"></path></svg>' +
    '</span> ';
var a11yissueicon = '<span class="a11yissueicon" title="' + _('Potentialy accessibility issue') + '">' + 
    '<svg role=img viewBox="0 0 16 16" stroke-width="1" fill="none" stroke-linecap="round"><title>'+_('Potentialy accessibility issue')+'</title><circle stroke="black" cx="8" cy="8" r="7"/><circle fill="black" cx="8" cy="4" r="1"/><path stroke="black" d="M4 5 L8 6 L12 5 M7.5 6 L7.75 8.5 L6.5 13 M8.5 6 L8.25 8.5 L9.5 13"/><path fill="orange" d="M12 8 L8 16 L16 16 z"/><path stroke="black" d="M12 10.5v3 M12 15v.1"/></svg>' +
    '</span> ';
var a11ygoodicon = '<span class="a11ygoodicon" title="' + _('Positive accessibility reviews') + '">' + 
    '<svg role=img viewBox="0 0 16 16" stroke-width="1" fill="none" stroke-linecap="round"><title>'+ _('Positive accessibility reviews')+'</title><circle stroke="black" cx="8" cy="8" r="7"/><circle fill="black" cx="8" cy="4" r="1"/><path stroke="black" d="M4 5 L8 6 L12 5 M7.5 6 L7.75 8.5 L6.5 13 M8.5 6 L8.25 8.5 L9.5 13"/></svg>' +
    '</span> ';
var wrongLibState = {};
function displayQuestionList(results) {
    if (typeof results === 'string') {  // error message
        $("#searcherror").text(results).show();
        $("#search").focus();
        return;
    }
    let searchcontext = 'manageq';
    if (qsearchaddr.match(/aid=/)) {
        searchcontext = 'addq';
    } else if (qsearchaddr.match(/did=/)) {
        searchcontext = 'adddrill';
    }
    // Selectable columns. Bit values must match getQsearchColDefs() in includes/userprefs.php.
    // qscolmask is set by the host page from the user's preferences.
    var colmask = (typeof qscolmask !== 'undefined') ? qscolmask : (searchcontext == 'manageq' ? 111 : 31);
    var coldefs = [
        {bit: 1, label: _('Info'), sort: 'S'},
        {bit: 2, label: _('Owner'), sort: 'S'},
        {bit: 4, label: _('Type'), sort: 'S'},
        {bit: 8, label: _('Times Used'), sort: 'N'},
        {bit: 16, label: _('Avg Time'), sort: 'N'},
        {bit: 32, label: _('Last Mod'), sort: 'D'},
        {bit: 64, label: _('ID'), sort: 'N'}
    ];
    var showcols = {};
    var $theadRow = $('<tr>').append(
        $('<th>').append($('<span class="sr-only">').text(_('Select'))),
        $('<th>').text(_('Description')),
        $('<th>').text(_('Actions'))
    );
    var sortinit = [false,'S',false];
    for (var ci = 0; ci < coldefs.length; ci++) {
        var cd = coldefs[ci];
        if (colmask & cd.bit) {
            showcols[cd.bit] = true;
            $theadRow.append($('<th>').text(cd.label));
            sortinit.push(cd.sort);
        }
    }
    var colcnt = sortinit.length;
    var $thead = $('<thead>').append($theadRow);
    var $tbody = $('<tbody>');
    var lastlib = -1;
    var existingq = [];
    wrongLibState = {};
    if (typeof itemarray !== 'undefined') {
        getExistingQuestions(itemarray, existingq);
    }
    for (var i in results['qs']) {
        // show lib/assess titles
        var q = results['qs'][i];
        wrongLibState[i] = [q['junkflag'], q['libitemid']];
        if (results.type=='libs' && q['libid'] != lastlib) {
            $tbody.append($('<tr>').append($('<td>').attr('colspan', colcnt).append($('<b>').append(results.names[q['libid']]))));
            lastlib = q['libid'];
        } else if (results.type=='assess' && q['grp'] != lastlib) {
            $tbody.append($('<tr>').append($('<td>').attr('colspan', colcnt).append($('<b>').append(results.names[q['grp']]))));
            lastlib = q['grp'];
        }
        if (q['rowtype'] === 'text') {
            var $tCheckboxTd = $('<td>').append(
                $('<input type="checkbox" name="nchecked[]">').attr({
                    id: 'qo'+i,
                    value: q['id'],
                    'aria-labelledby': 'qd'+i
                })
            );
            var $tLabel = $('<label>').attr({'for': 'qo'+i, id: 'qd'+i});
            if (q['ispage'] == 1 && q['pagetitle']) {
                $tLabel.append($('<span class="qsearch-text-badge">').text(_('Page')));
                $tLabel.append(' ', $('<b>').append(q['pagetitle']));
                if (q['description']) {
                    $tLabel.append(' — ');
                }
            } else {
                $tLabel.append($('<span class="qsearch-text-badge">').text(_('Text')), ' ');
            }
            if (q['description']) {
                $tLabel.append(q['description']);
            } else if (!q['pagetitle']) {
                $tLabel.append($('<em>').text(_('(Empty text)')));
            }
            var $tFullDiv = $('<div class="qsearch-text-full intro skipmathrender" style="display:none">').attr('id', 'qtextfull'+i);
            var $tDescrTd = $('<td class="qsearch-text-descr">').append($tLabel, $tFullDiv);

            var $tPreviewBtn = $('<button type="button" class="secondary">')
                .attr({'aria-expanded': 'false', 'aria-controls': 'qtextfull'+i})
                .text(_('Preview'))
                .on('click', (function(rowid, tItem) {
                    return function() {
                        var $full = $('#qtextfull'+rowid);
                        var showing = $full.is(':visible');
                        if (showing) {
                            $full.hide().empty();
                            $(this).attr('aria-expanded', 'false').text(_('Preview'));
                        } else {
                            $full.empty();
                            if (tItem['ispage'] == 1 && tItem['pagetitle']) {
                                $full.append($('<h4>').append(tItem['pagetitle']));
                            }
                            $full.append(tItem['text'] || $('<em>').text(_('(Empty text)')));
                            $full.removeClass('skipmathrender').show();
                            rendermathnode($full[0]);
                            $(this).attr('aria-expanded', 'true').text(_('Hide'));
                        }
                    };
                })(i, q));
            var $tActionsTd;
            if (curaid > 0 && typeof addusingdefaults === 'function') {
                var $tActionsMenu = $('<ul role="menu" class="dropdown-menu dropdown-menu-right">');
                var $tAddLink = $('<a href="#">')
                    .text(_('Add'))
                    .on('click', (function(tid) {
                        return function(e) {
                            e.preventDefault();
                            addusingdefaults(false, [tid]);
                        };
                    })(q['id']));
                $tActionsMenu.append($('<li>').append($tAddLink));
                var $tDropdownToggle = $('<button type="button" class="dropdown-toggle arrow-down secondary" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">')
                    .append($('<span class="sr-only">').text(_('More')));
                $tActionsTd = $('<td>').append(
                    $('<div class="dropdown splitbtn nowrap">').append($tPreviewBtn, $tDropdownToggle, $tActionsMenu)
                );
            } else {
                $tActionsTd = $('<td class="nowrap">').append($tPreviewBtn);
            }
            var $tRow = $('<tr class="qsearch-text-row">').append(
                $tCheckboxTd,
                $tDescrTd,
                $tActionsTd
            );
            if (showcols[1]) { $tRow.append($('<td>')); }
            if (showcols[2]) { $tRow.append($('<td>')); }
            if (showcols[4]) { $tRow.append($('<td>').text(_('text'))); }
            if (showcols[8]) { $tRow.append($('<td class="c">')); }
            if (showcols[16]) { $tRow.append($('<td class="c">')); }
            if (showcols[32]) { $tRow.append($('<td>')); }
            if (showcols[64]) { $tRow.append($('<td>')); }
            $tbody.append($tRow);
            continue;
        }
        // build feature icons (static, trusted markup - only translated strings are interpolated)
        var $features = $('<td class="nowrap">');
        if ((q['extrefval']&1)==1) {
            var altbase = (q['extrefval']&3)==3 ? _("Captioned video") : _("Video");
            $features.append(
                $('<div class="inlinediv">').attr('title', altbase).append(
                    $('<img width="16">').attr({
                        src: staticroot + '/img/video2' + ((q['extrefval']&3)==3 ? 'cc' : '') + '.svg',
                        alt: altbase
                    })
                )
            );
        }
        if ((q['extrefval'] & 4) == 4) {
            $features.append($('<img width="16">').attr({
                src: staticroot + '/img/page.svg',
                alt: _('Help Resource'),
                title: _('Help Resource')
            }));
        }
        if ((q['extrefval'] & 8) == 8) {
            $features.append($('<img width="16">').attr({
                src: staticroot + '/img/written.svg',
                alt: _('Written example'),
                title: _('Written example')
            }));
        }
        if (q['mine'] == 1) {
            $features.append($('<span>').attr('title', _('My Question')).html(
                '<svg role=img viewBox="0 0 24 24" width="16" height="16" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><title>' + _('My Question') + '</title><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>'
            ));
        }
        if (q['userights'] == 0) {
            $features.append($('<span>').attr('title', _('Private')).html(
                '<svg role=img viewBox="0 0 24 24" width="16" height="16" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round" class="css-i6dzq1"><title>' + _('Private') + '</title><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>'
            ));
        }
        if (q['isrand'] == 0) {
            $features.append($('<span>').attr('title', _('Not Randomized')).html(
                '<svg role=img viewBox="0 0 24 24" width="16" height="16" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round" class="css-i6dzq1"><title>' + _('Not Randomized') + '</title><polyline points="17 1 21 5 17 9"></polyline><path d="M3 11V9a4 4 0 0 1 4-4h14"></path><polyline points="7 23 3 19 7 15"></polyline><path d="M21 13v2a4 4 0 0 1-4 4H3"></path><line stroke="#f00" x1="5" y1="1" x2="19" y2="23"></line></svg>'
            ));
        }
        var descrclass = '';
        var $descricon = null;
        if (q['broken'] == 1) {
            descrclass = 'qbroken';
            $descricon = $('<span>').attr('title', _('Marked as broken')).html(
                '<svg viewBox="0 0 24 24" width="16" height="16" stroke="#f66" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M19.7 1.3 19.6 9 16.2 6.3 13.8 11.3 10.5 8.3 7 11.7 3.6 9.2l0-7.9z" class="a"></path><path d="m19.7 22.9 0-7.8-2-1.4-3.1 4-3.3-3-3.8 3.8-4-3.9v8.4z" class="a"></path></svg>'
            );
        } else if (q['junkflag'] == 1 && results.type=='libs') {
            descrclass = 'qwronglib';
            $descricon = $(wronglibicon);
        } else if (existingq.indexOf(parseInt(q['id'])) !== -1) {
            descrclass = 'qinassess';
        } else if (q['userights'] == 0) {
            descrclass = 'qisprivate';
        }
        // build action dropdown

        var addqaddr = 'modquestion' +
            (assessver > 1 ? "2" : "") +
            ".php?qsetid=" + q['id'] +
            "&aid=" + curaid +
            "&cid=" + curcid +
            '&from=addq2';
        var editqaddr = 'moddataset.php?id=' + q['id'] +
            (curaid > 0 ? ("&aid=" + curaid) : "") +
            "&cid=" + curcid +
            (curaid > 0 ? ('&from=addq2&frompot=1') : "");

        var $actionsMenu = $('<ul role="menu" class="dropdown-menu dropdown-menu-right">');
        if (curaid > 0) {
            $actionsMenu.append($('<li>').append($('<a>').attr('href', addqaddr).text(_('Add'))));
        }
        $actionsMenu.append($('<li>').append($('<a>').attr('href', editqaddr + '&viewonly=1').text(_('View Code'))));
        if (q['canedit']==1) {
            $actionsMenu.append($('<li>').append($('<a>').attr('href', editqaddr).text(_('Edit Code'))));
        }
        $actionsMenu.append($('<li>').append($('<a>').attr('href', editqaddr + '&template=true').text(_('Template (Copy)'))));
        if (results.type=='libs') {
            var $wronglibA = $('<a href="#" class="wronglibtoggle">')
                .text((q['junkflag'] == 1) ? _('Un-mark as in wrong library') : _('Mark as in wrong library'))
                .on('click', (function(rowid) {
                    return function(e) {
                        e.preventDefault();
                        toggleWrongLibFlag(rowid);
                    };
                })(i));
            $actionsMenu.append($('<li>').append($wronglibA));
        }
        if (q['canedit']==1) {
            $actionsMenu.append($('<li class="divider">'));
            $actionsMenu.append($('<li>').append($('<a>').attr('href', 'manageqset.php?cid=' + curcid + '&transfer=' + q['id']).text(_('Transfer'))));
            $actionsMenu.append($('<li>').append($('<a>').attr('href', 'manageqset.php?cid=' + curcid + '&remove=' + q['id']).text(_('Delete'))));
        }

        var $previewBtn = $('<button type="button" class="secondary">')
            .text(_('Preview'))
            .on('click', (function(rowid, qid) {
                return function() {
                    previewq('selq', 'qo'+rowid, qid, true, false);
                };
            })(i, q['id']));

        var $dropdownToggle = $('<button role="button" class="dropdown-toggle arrow-down secondary" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">')
            .append($('<span class="sr-only">').text('More'));

        var $actionsTd = $('<td>').append(
            $('<div class="dropdown splitbtn nowrap">').append($previewBtn, $dropdownToggle, $actionsMenu)
        );

        var $checkboxTd = $('<td>').append(
            $('<input type="checkbox" name="nchecked[]">').attr({id: 'qo'+i, value: q['id'], "title": 'ID '+q['id']})
        );

        var $descrTd = $('<td>');
        if (descrclass) {
            $descrTd.addClass(descrclass);
        }
        var $label = $('<label>').attr({'for': 'qo'+i, id: 'qd'+i});
        if ($descricon) {
            $label.append($descricon);
        }
        $label.append(q['description']);
        $descrTd.append($label);

        // build row
        var $row = $('<tr>').append(
            $checkboxTd,
            $descrTd,
            $actionsTd
        );
        if (showcols[1]) {
            $row.append($features);
        }
        if (showcols[2]) {
            $row.append($('<td>').append($('<span>', {text: q['ownershort'], "data-tip": _('Question ID') + ' ' + q['id']})));
        }
        if (showcols[4]) {
            $row.append($('<td>').text(q['qtype']));
        }
        if (showcols[8]) {
            $row.append($('<td class="c">').text(q['times']));
        }
        if (showcols[16]) {
            var $avgTd = $('<td class="c">');
            if (q['meantimen'] > 3) {
                var tipHtml = _('Avg score on first try: ') + q['meanscore'] + '%'
                    + '\n' + _('Avg time on first try: ') + q['meantime'] + _(' min')
                    + '\n' + 'σ=' + q['sdtime']
                    + '\nN=' + q['meantimen'];
                $avgTd.append(
                    $('<span>').attr('data-tip', tipHtml).text(q['meantime'])
                );
            }
            $row.append($avgTd);
        }
        if (showcols[32]) {
            $row.append($('<td>').text(q['lastmod']));
        }
        if (showcols[64]) {
            $row.append($('<td>').append(q['id']));
        }
        $tbody.append($row);
    }
    $("#myTable").empty().append($thead, $tbody);
    rendermathnode(document.getElementById("myTable"));
    setupTooltips("#myTable");

    initSortTable('myTable', sortinit);
    $(".dropdown-toggle").dropdown();
    if (window.top == window.self && document.getElementById("addbar")) {
         $("#selq input[type=checkbox]").on("change", function () {
             if (!$("#addbar").hasClass("nofooterbar")) {
                $("#addbar").addClass("footerbar");
             }
             $("#addbar.footerbar").toggleClass("sr-only", $("#selq input[type=checkbox]:checked").length == 0);
         });
    }
    if (results.hasOwnProperty('next') || results.hasOwnProperty('prev')) {
        $("#searchnums").show();
        $("#searchnumvals").text((results.offset+1) + '-' + (results.offset + results.qs.length));
    } else {
        $("#searchnums").hide();
    }
    if (results.hasOwnProperty('next')) {
        var resnext = results.next;
        $("#searchnext").show().off('click').on('click', function (e) {
            e.preventDefault();
            doQuestionSearch(resnext);
        });
    } else {
        $("#searchnext").hide();
    }
    if (results.hasOwnProperty('prev')) {
        var resprev = results.prev;
        $("#searchprev").show().off('click').on('click', function (e) {
            e.preventDefault();
            doQuestionSearch(resprev);
        });
    } else {
        $("#searchprev").hide();
    }
}
function updateInAssessMarkers() {
    var existingq = [];
    if (itemarray) {
        getExistingQuestions(itemarray, existingq);

    }
    $("#selq tbody tr").each(function(i,el) {
        if (el.childNodes.length == 1 || $(el).hasClass('qsearch-text-row')) { return; }
        $(el.childNodes[1]).toggleClass('qinassess', 
            existingq.indexOf(parseInt(el.childNodes[0].firstChild.value)) !== -1);
    });
}

function toggleWrongLibFlag(row) {
    saveWrongLibFlag([row]);
}
function toggleWrongLibFlags(newstate) {
    var checked = [];
    $("#selq input[type=checkbox]:checked").each(function() {
        if (this.value.match(/^text:/)) { return; }
        var row = this.id.substring(2);
        if (wrongLibState[row] && newstate != wrongLibState[row][0]) { 
            // change it
            checked.push(row);
        }
    });
    if (checked.length == 0) { return; }
    saveWrongLibFlag(checked);
}

function saveWrongLibFlag(rows) {
    var rownums = rows;
    var newstates = [];
    var libitemids = [];
    for (var i=0; i<rownums.length; i++) {
        newstates.push(1 - wrongLibState[rownums[i]][0]);
        libitemids.push(wrongLibState[rownums[i]][1]);
    }
    $.ajax({
        url: JunkFlagsaveurl,
        method: 'POST',
        data: {
            flags: newstates.join(','),
            libitemids: libitemids.join(',')
        },
        dataType: 'text'
    }).done(function(msg) {
        var ischanged = msg.split(/,/);
        for (var i=0; i<rownums.length; i++) {
            if (ischanged[i] == 'OK') {
                wrongLibState[rownums[i]][0] = newstates[i];
                var row = $("#qo"+rownums[i]).parent().parent();
                var descr = row.find("td:nth-child(2)");
                var wronglibtoggle = row.find(".wronglibtoggle");
                if (newstates[i] == 1) { // mark as wrong lib
                    descr.prepend(wronglibicon).addClass("qwronglib");
                    wronglibtoggle.text(_("Un-mark as in wrong library"));
                } else {
                    descr.find(".wronglibicon").remove();
                    descr.removeClass("qwronglib");
                    wronglibtoggle.text(_("Mark as in wrong library"));
                }
            }
        }
    });
}

function previewq(formn,loc,qn,docheck,onlychk) {
    var addr = previewqaddr+'&qsetid='+qn;
    if (formn!=null) {
         addr +='&formn='+formn;
    }
    if (loc!=null) {
        addr +='&loc='+loc;
    }
    if (docheck) {
       addr += '&checked=1';
    }
    if (onlychk) {
       addr += '&onlychk=1';
    }
    let leftpos = screen.left ?? screen.availLeft ?? 0;
    let toppos = screen.top ?? screen.availTop ?? 0;

    previewpop = window.open(addr,'Testing','width='+(.4*screen.width)+',height='+(.8*screen.height)+',scrollbars=1,resizable=1,status=1,top='+(toppos+20)+',left='+(.6*screen.width-20+leftpos));
    previewpop.focus();
 }
 function sethighlightrow(loc) {
     $("tr.highlight").removeClass("highlight");
     $("#"+loc).closest("tr").addClass("highlight");
 }
 function previewsel(formn) {
     var form = document.getElementById(formn);
     for (var e = 0; e < form.elements.length; e++) {
         var el = form.elements[e];
         if (el.type == 'checkbox' && el.name=='nchecked[]' && el.checked && !el.value.match(/^text:/)) {
             previewq(formn,el.id,el.value,true,true);
             return false;
         }
     }
     alert("No questions selected");
 }
 function getnextprev(formn,loc,onlychk) {
     var onlychk = (onlychk == null) ? false : true;
     var form = document.getElementById(formn);
     if (form==null) {
         return null;
     }
     var prevl = 0; var nextl = 0; var found=false;
     var prevq = 0; var nextq = 0;
     var cntchecked = 0;  var remaining = 0;
     var looking = true;
     for (var e = 0; e < form.elements.length; e++) {
         var el = form.elements[e];
         if (typeof el.type == "undefined" || el.value.match(/text/)) {
             continue;
         }
         if (((el.type == 'checkbox' && el.name=='nchecked[]') || ((el.type=='checkbox' || el.type=='hidden') && el.name=='checked[]')) && (!onlychk || el.checked)) {
             if (el.checked) {
                 cntchecked++;
             }
             if (looking) {
                 if (found) {
                     nextq = el.value;
                     nextl = el.id;
                     remaining++;
                     looking=false;//break;
                 } else if (el.id==loc) {
                     found = true;
                 } else {
                     prevq = el.value;
                     prevl = el.id;
                 }
             } else {
                 remaining++;
             }
         }
     }
     if (formn=='curqform') {
         if (prevl!=0) {
             prevq = document.getElementById('o'+prevl).value;
         }
         if (nextl!=0) {
             nextq = document.getElementById('o'+nextl).value;
         }
     }
     return ([[prevl,prevq],[nextl,nextq],cntchecked,remaining]);
 }
 
 function chkAll(frm, arr, mark) {
   for (i = 0; i <= frm.elements.length; i++) {
    try{
      if(frm.elements[i].name == arr) {
        frm.elements[i].checked = mark;
      }
    } catch(er) {}
   }
 }
 
 function alllibs() {
     cursearchtype = 'all';
     curlibs = '';
     $("#cursearchtype").text(_('All Libraries'));
     $("#libnames").parent().hide();
     var cursearch = document.getElementById("search").value;
     if (cursearch.trim() != '') {
         doQuestionSearch();
     } else {
         document.getElementById("search").focus();
     }
 }
 
 function libselect() {
     var listlibs = '';
     if (cursearchtype == 'libs') {
         listlibs = curlibs;
     }
     GB_show(_('Library Select'),'libtree3.php?cid='+curcid+'&libtree=popup&libs='+listlibs,500,500);
 }

 function setlib(libs) {
     //document.getElementById("libs").value = libs;
     curlibs = libs;
     cursearchtype = 'libs';
     $("#cursearchtype").text(_('In Libraries'));
     doQuestionSearch();
 }
 function setlibnames(libn) {
     document.getElementById("libnames").textContent = libn.replace(/\s*<span.*?<\/span.*?>/g,'').replace(/\s+/g,' ').trim();
     $("#libnames").parent().show();

    // this gets called after setlib, so we'll check for and update history here
    setlibhistory();
 }

 var recentlibs = {'ids':[], 'names':[]};
 if (isLocalStorageAvailable()) {
    var storagerecentlibs = window.localStorage.getItem('recentlibs');
    if (storagerecentlibs !== null) {
        recentlibs = JSON.parse(storagerecentlibs);
    }
 } else {
    var cookierecentlibs = readCookie("recentlibs");
    if (cookierecentlibs !== null) {
        recentlibs = JSON.parse(decodeURIComponent(cookierecentlibs));
    }
}

 function setlibhistory() {
    var curloc = recentlibs.ids.indexOf(curlibs);
    if (curloc != -1) { // remove if already in list
        recentlibs.ids.splice(curloc,1);
        recentlibs.names.splice(curloc,1);
    }
    recentlibs.ids.unshift(curlibs);
    let curnames = document.getElementById("libnames").textContent.replace(/&\w+;/g,'');
    curnames = curnames.length > 50 ? curnames.substring(0,49) + "..." : curnames;
    recentlibs.names.unshift(curnames);
    
    if (recentlibs.ids.length > 6) {
        recentlibs.ids.pop();
        recentlibs.names.pop();
    }
    if (isLocalStorageAvailable()) {
        window.localStorage.setItem('recentlibs', JSON.stringify(recentlibs));
    } else {
        setCookie("recentlibs", JSON.stringify(recentlibs));
    }
    if (recentlibs.ids.length > 1) {
        if (curcid === 'admin' || curcid == 0) {
            $('#searchtypemenu').children(":nth-child(n+3)").remove();
        } else {
            $('#searchtypemenu').children(":nth-child(n+4)").remove();
        }
        $('#searchtypemenu').append($("<li>", {
            text: _("Recent Libraries"),
            class: "dropdown-header"
        }));
        for (var i=1; i<recentlibs.ids.length; i++) {
            const curi = i;
            let libname = recentlibs.names[curi];
        
            $('#searchtypemenu').append($("<li>").append($("<a>", {
                click: function (e) {
                    setlib(recentlibs.ids[curi]);
                    setlibnames(recentlibs.names[curi]);
                    $(document).trigger("click"); // for some reason not happening automatically
                    return false;
                },
                href: "#",
                role: "button",
                text: libname
            })));
        }
    }
 }
 function assessselect() {
     var lista = '';
     if (cursearchtype == 'assess') {
         lista = curlibs;
     }
     GB_show('Assessment Select',aselectaddr+'&curassess='+lista,900,500);
 }
 function setassess(aids) {
     curlibs = aids;
     cursearchtype = 'assess';
     $("#cursearchtype").text(_('In Assessments'));
     doQuestionSearch();
 }
 function setassessnames(aidn) {
     document.getElementById("libnames").textContent = aidn.replace(/<span.*?<\/span.*?>/g,'');
     $("#libnames").parent().show();
 }
 
 function prePageChange() {
     if ($("#selq input[type=checkbox]:checked").length > 0) {
         return confirm(_('You have questions selected which will get lost if you continue.  Continue anyway?'));
     } else {
         return true;
     }
 }

 function isLocalStorageAvailable(){
    var test = 'test';
    try {
        localStorage.setItem(test, test);
        localStorage.removeItem(test);
        return true;
    } catch(e) {
        return false;
    }
 }

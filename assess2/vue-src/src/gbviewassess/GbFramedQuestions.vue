<template>
  <div ref="container" class="gbf-container">
    <div class="gbf-list">
      <template v-if="swgen">
        <div ref="swHead" class="gbf-head">
          <div class="headerpane">
            <strong>{{ $t('work-gbtitle') }}</strong>
          </div>
        </div>
        <div ref="swDet" class="gbf-det">
          <div class="gbf-close"></div>
        </div>
      </template>
      <template v-for="(qdata, qn) in questions" :key="qn">
        <div
          :id="'qwrap' + (qn+1)"
          class="gbf-head"
          :ref="(el) => { heads[qn] = el; }"
        >
          <inter-question-text-list
            pos="beforeexact"
            :qn="qn"
            v-show="!hidetexts"
            :active="!hidetexts"
            :lastq="lastq"
            :textlist="textlist"
          />
          <gb-question-header
            :qn="qn"
            :versions="qdata"
            :selected="qver[qn]"
            :submitby="submitby"
            :drilldata="isdrill ? drilldata[qn] : null"
            @setversion="(q, v) => $emit('setversion', q, v)"
          />
          <button type="button" class="qrender-viewbtn" @click="viewQuestion(qn)">
            {{ viewLabel(qn) }}
          </button>
        </div>
        <div class="gbf-det" :ref="(el) => { dets[qn] = el; }">
          <gb-score-details
            :showfull="true"
            :canedit="canedit"
            :qdata="qdata[qver[qn]]"
            :qn="qn"
            :framed="true"
            @submitform="$emit('submitform')"
          />
        </div>
      </template>
    </div>
  </div>
</template>

<script>
// Gradebook detail question list in "framed" mode: question content (and
// shown work / all tries) renders in one sandboxed iframe on the sandbox
// domain (javascript/qrenderhost.js + assess2/qrender.php); this component
// keeps the per-question header and score details here, positioned over
// gaps the frame leaves for them. See gradebook-isolation-plan.md.
//
// Vue owns the header/score elements' DOM order (host option reorder:false);
// rows are shown/hidden through the host's layout, not v-show, since the
// host controls those elements' display.
import GbQuestionHeader from '@/gbviewassess/GbQuestionHeader.vue';
import GbScoreDetails from '@/gbviewassess/GbScoreDetails.vue';
import InterQuestionTextList from '@/components/InterQuestionTextList.vue';
import { questionPayload, workPayload } from './gbqrender';

export default {
  name: 'GbFramedQuestions',
  props: [
    'questions', 'qver', 'showquestion', 'oneatatime', 'curqn', 'canedit',
    'isdrill', 'drilldata', 'textlist', 'lastq', 'hidetexts', 'submitby', 'swgen',
    'showallwork', 'previewfiles', 'showans', 'sidebyside', 'floating'
  ],
  emits: ['setversion', 'submitform'],
  components: { GbQuestionHeader, GbScoreDetails, InterQuestionTextList },
  computed: {
    visible () {
      return this.questions.map((q, qn) =>
        !!this.showquestion[qn] && (!this.oneatatime || this.curqn === qn));
    },
    layoutKey () {
      return (this.swgen ? 'w' : '') + this.visible.map(v => v ? 1 : 0).join('');
    },
    payloads () {
      const t = (k, a) => this.$t(k, a);
      return this.questions.map((qdata, qn) => {
        const qd = qdata[this.qver[qn]];
        if (!qd) {
          return null; // version data not loaded yet
        }
        return questionPayload(qn, qd, {
          disabled: !this.canedit,
          submitby: this.submitby
        }, t);
      });
    },
    swPayload () {
      if (!this.swgen) {
        return null;
      }
      return workPayload(this.swgen.work, this.swgen.time, (k, a) => this.$t(k, a));
    }
  },
  created () {
    // element refs and last-sent payloads: not reactive
    this.heads = {};
    this.dets = {};
    this.sent = {};
    this.host = null;
    this.pendingScroll = null;
  },
  mounted () {
    const cfg = window.qrenderConfig;
    this.host = new window.QRenderHost({
      container: this.$refs.container,
      rendererUrl: cfg.rendererUrl,
      sandboxOrigin: cfg.sandboxOrigin,
      mqEnabled: cfg.mqEnabled,
      reorder: false,
      // first header before the frame in reading order (Tab steps over the
      // frame; "View Question N" enters it)
      insertAfter: this.$refs.swHead || this.heads[0]
    });
    this.host.onGeometry = () => {
      if (this.pendingScroll !== null && this.heads[this.pendingScroll]) {
        this.heads[this.pendingScroll].scrollIntoView();
        this.pendingScroll = null;
      }
      if (typeof window.sendLTIresizemsg === 'function') {
        window.sendLTIresizemsg();
      }
    };
    this.relayout();
    this.sendPayloads();
    this.host.op('showallwork', this.showallwork);
    this.host.op('previewallfiles', this.previewfiles);
    this.host.op('showallans', this.showans);
    this.host.op('sidebyside', this.sidebyside);
    if (this.floating) {
      this.setFloating(true);
    }
  },
  beforeUnmount () {
    if (this.host) {
      this.host.destroy();
    }
  },
  methods: {
    viewLabel (qn) {
      return window._('View') + ' ' + this.$t('question_n', { n: qn + 1 });
    },
    viewQuestion (qn) {
      this.host.focusSlot('s' + qn);
    },
    relayout () {
      const seq = [];
      if (this.swgen && this.$refs.swHead) {
        seq.push({ gap: 'swh', el: this.$refs.swHead });
        seq.push({ slot: 'sw', label: this.$t('work-gbtitle'), chrome: 'swd' });
        seq.push({ gap: 'swd', el: this.$refs.swDet });
      }
      this.questions.forEach((q, qn) => {
        if (!this.visible[qn] || !this.heads[qn] || !this.dets[qn]) {
          return;
        }
        seq.push({ gap: 'h' + qn, el: this.heads[qn] });
        seq.push({ slot: 's' + qn, label: this.$t('question_n', { n: qn + 1 }), chrome: 'd' + qn });
        seq.push({ gap: 'd' + qn, el: this.dets[qn] });
      });
      this.host.setLayout(seq);
    },
    // send only payloads that changed (version switches, lazy-loaded html,
    // cleared attempts) - re-rendering resets the question's state
    sendPayloads () {
      this.payloads.forEach((p, qn) => {
        if (p === null) {
          return;
        }
        const str = JSON.stringify(p);
        if (this.sent['s' + qn] !== str) {
          this.sent['s' + qn] = str;
          this.host.render('s' + qn, p);
        }
      });
      if (this.swPayload) {
        const str = JSON.stringify(this.swPayload);
        if (this.sent.sw !== str) {
          this.sent.sw = str;
          this.host.render('sw', this.swPayload);
        }
      }
    },
    setFloating (on) {
      this.host.setFloating(on, () => this.questions.map((q, qn) => ({
        slot: 's' + qn, gap: this.dets[qn]
      })).filter(it => !!it.gap));
    },
    // scroll to a question once the frame has laid it out
    scrollToQuestion (qn) {
      this.pendingScroll = qn;
      setTimeout(() => {
        if (this.pendingScroll === qn && this.heads[qn]) {
          this.heads[qn].scrollIntoView();
          this.pendingScroll = null;
        }
      }, 500);
    }
  },
  watch: {
    layoutKey: {
      handler () {
        this.$nextTick(() => this.relayout());
      },
      flush: 'post'
    },
    payloads: {
      handler () {
        this.sendPayloads();
      },
      flush: 'post'
    },
    swPayload: {
      handler () {
        this.$nextTick(() => {
          this.relayout();
          this.sendPayloads();
        });
      },
      flush: 'post'
    },
    showallwork (v) { this.host.op('showallwork', v); },
    previewfiles (v) { this.host.op('previewallfiles', v); },
    showans (v) { this.host.op('showallans', v); },
    sidebyside (v) { this.host.op('sidebyside', v); },
    floating (v) { this.setFloating(v); }
  }
};
</script>

<style>
.gbf-head .headerpane {
  background-color: #eee;
  padding: 8px;
  border: 1px solid #ccc;
  border-bottom: 0;
}
.gbf-head > .headerpane:first-of-type, .gbf-head .headerpane:first-child {
  border-radius: 4px 4px 0 0;
}
.gbf-head .drill-history {
  background-color: #fff;
}
.gbf-det .scoredetails, .gbf-det .gbf-close {
  border: 1px solid #ccc;
  border-radius: 0 0 4px 4px;
  margin-bottom: 16px;
  background-color: #fff;
}
.gbf-det .gbf-close {
  height: 4px;
}
</style>

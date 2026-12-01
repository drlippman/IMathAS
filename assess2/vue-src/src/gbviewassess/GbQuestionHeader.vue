<template>
  <div class="headerpane">
    <strong>
      {{ $t('question_n', {n: qn+1}) }}.
    </strong>
    <em v-if="qdata.extracredit" class="small subdued">
      {{ $t('extracredit') }}
    </em>

    <gb-question-select
      v-if = "submitby === 'by_question'"
      :versions="versions"
      :selected="selected"
      :qn="qn"
      @setversion = "(q, v) => $emit('setversion', q, v)"
      class = "med-left"
    />
    <span v-else-if = "qdata.hasOwnProperty('gbscore') && qdata.gbscore !== 'N/A'">
      {{ $t('gradebook-score') }}:
      <strong>
        {{ qdata.gbscore }}/{{ qdata.points_possible }}
      </strong>
    </span>
    <span v-if="qdata.useda11yalt"> ({{ $t('gradebook-a11yalt') }})</span>
  </div>
  <div
    v-if="drilldata && drilldata.drillresults && drilldata.drillresults.length > 0"
    class="drill-history headerpane"
  >
    <strong>{{ $t('drill-history_title') }}</strong>
    <ul>
      <li v-for="(r, idx) in drilldata.drillresults" :key="idx">
        {{ r.completed_disp }}: {{ drillResultLabel(r) }}
      </li>
    </ul>
  </div>
</template>

<script>
// Question header pane (number, score / version select, drill history) for
// the gradebook detail view - shared by the inline question list and the
// framed one (GbFramedQuestions.vue).
import GbQuestionSelect from '@/gbviewassess/GbQuestionSelect.vue';
import { drillGoalMixin } from '@/mixins/drillGoalMixin';

export default {
  name: 'GbQuestionHeader',
  props: ['qn', 'versions', 'selected', 'submitby', 'drilldata'],
  emits: ['setversion'],
  components: { GbQuestionSelect },
  mixins: [drillGoalMixin],
  computed: {
    qdata () {
      return this.versions[this.selected];
    }
  }
};
</script>

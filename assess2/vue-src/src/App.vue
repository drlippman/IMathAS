<template>
  <div id="app" role="main" :class="{ 'claim-blocked': claimBlocked }"
    :inert="claimBlocked ? '' : null"
  >
    <div v-if="!assessInfoLoaded">
      {{ $t('loading') }}
    </div>

    <!-- unmounted entirely once the attempt is claimed elsewhere -->
    <router-view v-if="assessInfoLoaded && !claimLost"/>

    <alert-dialog
      v-if="isStatusMsg"
      :msg="errorMsg"
      :lastpos="lastPos"
    />
    <error-dialog
      v-else-if="hasError"
      :errormsg="errorMsg"
      :lastpos="lastPos"
      @clearerror="clearError"
    />
    <!-- teleported out of #app, which is inert while blocked; an inert
      ancestor would hide the overlay from screenreaders too -->
    <teleport to="body">
      <claim-overlay v-if="claimLost || claimOffline" :lost="claimLost"/>
    </teleport>
    <due-dialog v-if="showDueDialog"/>
    <confirm-dialog
      v-if="confirmObj !== null"
      :data="confirmObj"
      :lastpos="lastPos"
      @close="closeConfirm"
    />
  </div>
</template>

<script>
import { store, actions } from '@/basicstore';
import ErrorDialog from '@/components/ErrorDialog.vue';
import AlertDialog from '@/components/AlertDialog.vue';
import DueDialog from '@/components/DueDialog.vue';
import ClaimOverlay from '@/components/ClaimOverlay.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import './assess2.css';

export default {
  components: {
    ErrorDialog,
    AlertDialog,
    DueDialog,
    ClaimOverlay,
    ConfirmDialog
  },
  data: function () {
    return {
      prewarned: false
    };
  },
  computed: {
    assessInfoLoaded () {
      return (store.assessInfo !== null);
    },
    claimLost () {
      return store.claimLost;
    },
    claimOffline () {
      return store.claimOffline;
    },
    claimBlocked () {
      return store.claimLost || store.claimOffline;
    },
    hasError () {
      return (store.errorMsg !== null);
    },
    errorMsg () {
      return store.errorMsg;
    },
    isStatusMsg () {
      // messages for actions that proceed on their own, so nothing to dismiss.
      // If the action then fails, handleError replaces errorMsg and the
      // regular ErrorDialog takes over.
      return (store.errorMsg === 'timesup_submitting' ||
        store.errorMsg === 'workafter_submitting');
    },
    confirmObj () {
      return store.confirmObj;
    },
    assessName () {
      return store.assessInfo.name;
    },
    showDueDialog () {
      return store.show_enddate_dialog;
    },
    lastPos () {
      return store.lastPos;
    }
  },
  methods: {
    beforeUnload (evt) {
      if (Object.keys(store.autosaveQueue).length > 0) {
        actions.submitAutosave(false);
      }
      var unanswered = true;
      if (store.assessInfo.hasOwnProperty('questions')) {
        let qAnswered = 0;
        const nQuestions = store.assessInfo.questions.length;
        for (const i in store.assessInfo.questions) {
          if (store.assessInfo.questions[i].try > 0) {
            qAnswered++;
          }
        }
        if (qAnswered === nQuestions) {
          unanswered = false;
        }
      }
      if (store.noUnload) {
        // do nothing
      } else if (!store.inProgress && Object.keys(store.work).length > 0 && !this.prewarned) {
        evt.preventDefault();
        this.prewarned = false;
        return this.$t('unload-unsubmitted_work');
      } else if (!store.inProgress) {
        // do nothing
      } else if (Object.keys(actions.getChangedQuestions()).length > 0 &&
        !this.prewarned
      ) {
        evt.preventDefault();
        this.prewarned = false;
        return this.$t('unload-unsubmitted_questions');
      } else if (store.assessInfo.submitby === 'by_assessment' &&
        store.assessInfo.has_active_attempt &&
        !this.prewarned
      ) {
        evt.preventDefault();
        if (!unanswered) {
          return this.$t('unload-unsubmitted_done_assessment');
        } else {
          return this.$t('unload-unsubmitted_assessment');
        }
      }
      this.prewarned = false;
    },
    clearError () {
      store.errorMsg = null;
    },
    setClaimBlocked (blocked) {
      document.documentElement.classList.toggle('claim-blocked-scroll', blocked);
      if (blocked && document.activeElement && document.activeElement.blur) {
        document.activeElement.blur();
      }
    },
    closeConfirm () {
      store.confirmObj = null;
    }
  },
  watch: {
    claimBlocked (blocked) {
      this.setClaimBlocked(blocked);
    }
  },
  created () {
    if (window.MQeditor && window.MQeditor.setConfig) {
      window.MQeditor.setConfig({
        onDisable: () => {
          actions.disableMQ();
        }
      });
    }
    window.$(document).on('click', function (e) {
      store.lastPos = e.pageY;
    });
    window.$(document).on('focusin', function (e) {
      if (e.target && e.target.getBoundingClientRect) {
        store.lastPos = e.target.getBoundingClientRect().top;
      }
    });
    window.$(window).on('beforeunload', this.beforeUnload);
    // Give a warning if the assessment is quiz-style and not submitted
    // We're attaching this to breadcrumbs and nav buttons to avoid the default
    // beforeunload
    var self = this;
    window.$('a').not('#app a, a[href="#"]').on('click', function (e) {
      if (store.assessInfo.submitby === 'by_assessment' && store.assessInfo.has_active_attempt) {
        e.preventDefault();
        store.confirmObj = {
          body: 'unload-unsubmitted_assessment',
          action: () => {
            self.prewarned = true;
            window.location = e.currentTarget.href;
          }
        };
        return false;
      } else if (!store.inProgress && Object.keys(store.work).length > 0) {
        e.preventDefault();
        store.confirmObj = {
          body: 'unload-unsubmitted_work',
          action: () => {
            self.prewarned = true;
            window.location = e.currentTarget.href;
          }
        };
        return false;
      }
    });
  }
};
</script>

<style>
input + svg {
  vertical-align: middle;
}

.dropdown-menu a {
  text-decoration: none;
}

.fade-enter-active {
  transition: opacity .15s;
}
.fade-leave-active {
  transition: opacity .1s;
}
.fade-enter, .fade-leave-to /* .fade-leave-active below version 2.1.8 */ {
  opacity: 0;
}
</style>

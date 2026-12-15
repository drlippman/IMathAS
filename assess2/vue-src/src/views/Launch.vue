<template>
  <div class="home flexpanes">
    <div style="flex-grow: 1">
      <h1>{{ aInfo.name }}</h1>

      <div v-if="!aInfo.srready" class="sr-only">
        {{ $t('launch-a11ywarn') }}
        <button @click="showUserPrefs">
          {{ $t('lti-userprefs') }}
        </button>
      </div>

      <div v-if="aInfo.summary !== ''" class="med-below introtext" v-html="aInfo.summary" ref="summary"></div>

      <settings-list />

      <div class="settings-list">
        <div class="flexrow" v-if="aInfo.has_password">
          <div>
            <icons name="lock" size="small"/>
          </div>
          <password-entry v-model="password" @onenter="startAssess"/>
        </div>
        <div class="flexrow" v-if="aInfo.isgroup > 0">
          <div>
            <icons name="group" size="small" />
          </div>
          <group-entry @update-new-group="updateNewGroup" />
        </div>
      </div>

      <p
        class = "noticetext"
        v-if = "errorMsg !== null"
      >
        {{ errorMsg }}
      </p>

      <p
        v-if = "timeLimitExpired !== ''"
        class = "noticetext"
      >
        <icons name="alert" />
        {{ timeLimitExpired }}
        <br/>
        <span v-if = "timeLimitExt !== ''">
          <icons name="alert" />
          {{ timeLimitExt }}
        </span>
        <span v-else>
          <span v-if = "hasRetakes">
            {{  $t('setlist-submitretake') }}
          </span>
          <span v-else>
            {{  $t('setlist-submitnote') }}
          </span>
          <br/>
          <button
            type="button"
            class="primary"
            @click="endAssess"
          >
            {{ $t('closed-submit_now') }}
          </button>
        </span>
      </p>
      <p
        v-else-if="timeLimitExt !== ''"
        class = "noticetext"
      >
        <icons name="alert" />
        {{ timeLimitExt }}
      </p>

      <p v-if="canAddWork">
        {{ $t('work-add_prev') }}<br/>
        <button
          type="button"
          class="secondary"
          @click="$router.push('/showwork')"
        >
          {{ $t('work-add') }}
        </button>
      </p>
      <p v-if="showReset">
        {{ aInfo.standalone ? $t('launch-resetmsg_stored') : $t('launch-resetmsg') }}
        <br/>
        <button
          type="button"
          class="secondarybtn"
          @click="doReset"
        >
          {{ $t('launch-doreset') }}
        </button>
      </p>
      <p v-if="showTutorLinks">
        {{ $t('launch-gblinks') }}:
        <a :href="aInfo.tutor_gblinks[0]" target="_blank">{{ $t('launch-scorelist') }}</a> &nbsp;
        <a :href="aInfo.tutor_gblinks[1]" target="_blank">{{ $t('launch-itemanalysis') }}</a>
      </p>
      <p v-if="aInfo.view_as_stu" class="noticetext">
        {{ $t('launch-view_as_stu', {name: aInfo.stu_fullname}) }}
      </p>
      <p>
        <button
          v-if="okToLaunch"
          type="button"
          class="primary"
          @click="startAssess"
        >
          {{ startLabel }}
        </button>
        <input
          type="submit"
          style="display:none;"
          @click="startAssess"
          value="Submit"
        />
        <button
          v-if="showPreviewAll"
          class = "secondary"
          @click = "teacherPreviewAll"
        >
          {{ $t('closed-teacher_previewall_button') }}
        </button>
        <button
          v-if="hasExit"
          type="button"
          class="secondary"
          @click="exitAssess"
        >
          {{ $t('closed-exit') }}
        </button>
      </p>
    </div>
    <div v-if="aInfo.hasOwnProperty('prev_attempts') && aInfo.prev_attempts.length > 0" >
      <summary-gb-score v-if = "!aInfo.standalone" />
      <previous-attempts :caption = "$t('prev-previous_attempts')" />
    </div>
    <div v-else-if="showGbLink" class="pane-body">
      <p>
        <a :href="gbUrl">{{ $t('prev-viewingb') }}</a>
      </p>
    </div>
  </div>
</template>

<script>
import SettingsList from '@/components/launch/SettingsList.vue';
import PasswordEntry from '@/components/launch/PasswordEntry.vue';
import GroupEntry from '@/components/launch/GroupEntry.vue';
import PreviousAttempts from '@/components/PreviousAttempts.vue';
import SummaryGbScore from '@/components/summary/SummaryGbScore.vue';

import Icons from '@/components/widgets/Icons.vue';

import { store, actions } from '@/basicstore';

export default {
  name: 'Launch',
  components: {
    SettingsList,
    PasswordEntry,
    GroupEntry,
    SummaryGbScore,
    PreviousAttempts,
    Icons
  },
  data: function () {
    return {
      password: '',
      newGroupMembers: []
    };
  },
  computed: {
    aInfo () {
      return store.assessInfo;
    },
    errorMsg () {
      if (store.errorMsg === null) {
        return null;
      }
      return this.$t('error-' + store.errorMsg);
    },
    startLabel () {
      if (this.aInfo.has_active_attempt) {
        return this.$t('launch-continue_assess');
      } else if (this.aInfo.submitby === 'by_assessment' &&
        this.aInfo.prev_attempts.length > 0
      ) {
        return this.$t('launch-retake_assess');
      } else {
        return this.$t('launch-start_assess');
      }
    },
    timeLimitExpired () {
      if (store.timelimit_expired && store.timelimit_grace_expired &&
          this.aInfo.has_active_attempt
      ) {
        const expires = this.aInfo.timelimit_expires_disp;
        return this.$t('setlist-time_expired', { date: expires });
      } else {
        return '';
      }
    },
    timeLimitExt () {
      if (this.aInfo.timelimit_ext && this.aInfo.timelimit_ext > 0 &&
        this.aInfo.has_active_attempt
      ) {
        return this.$t('setlist-timelimit_ext', { n: this.aInfo.timelimit_ext });
      } else {
        return '';
      }
    },
    okToLaunch () {
      if (!this.showPreviewAll &&
        this.aInfo.isgroup === 3 &&
        this.aInfo.group_members.length === 0
      ) {
        // If it's instructor-created groups and not in a group yet
        return false;
      }
      if (this.aInfo.timelimit > 0 &&
        this.aInfo.has_active_attempt &&
        ((store.timelimit_expired &&
        this.aInfo.timelimit_type === 'kick_out') ||
        (store.timelimit_grace_expired &&
        this.aInfo.timelimit_type === 'allow_overtime')) &&
        this.timeLimitExt === ''
      ) {
        return false;
      }
      return true;
    },
    showPreviewAll () {
      return store.assessInfo.can_view_all && !this.aInfo.view_as_stu;
    },
    showReset () {
      return (this.aInfo.is_teacher || this.aInfo.standalone) &&
        !this.aInfo.view_as_stu &&
        (this.aInfo.has_active_attempt ||
          this.aInfo.prev_attempts.length > 0 ||
          this.aInfo.has_unsubmitted_scored
        );
    },
    hasExit () {
      return (window.exiturl && window.exiturl !== '');
    },
    canAddWork () {
      return ((!this.aInfo.has_active_attempt ||
        this.aInfo.submitby === 'by_question') &&
        this.aInfo.showwork_after &&
        (this.aInfo.showwork_cutoff === 0 || this.aInfo.showwork_cutoff_in > 0)
      );
    },
    showTutorLinks () {
      return this.aInfo.hasOwnProperty('tutor_gblinks');
    },
    hasRetakes () {
      return (this.aInfo.submitby === 'by_assessment' &&
        this.aInfo.prev_attempts.length + (this.aInfo.has_active_attempt ? 1 : 0) < this.aInfo.allowed_attempts
      );
    },
    showGbLink () {
      return (this.aInfo.is_lti &&
        this.aInfo.viewingb === 'immediately' &&
        this.aInfo.has_active_attempt &&
        !store.assessInfo.can_view_all
      );
    },
    gbUrl () {
      let url = 'gbviewassess.php?';
      url += 'cid=' + store.cid;
      url += '&aid=' + store.aid;
      url += '&uid=' + store.uid;
      return url;
    }
  },
  methods: {
    startAssess () {
      if (!this.okToLaunch) { return; }
      const timelimit = this.aInfo.timelimit;
      if (this.aInfo.has_password) {
        // hacky fix for when the password is entered programatically
        const v = document.getElementById('password');
        if (v && v.value !== this.password) {
          this.password = v.value;
        }
      }
      if (timelimit === 0) {
        this.reallyStartAssess();
      } else {
        store.confirmObj = {
          body: 'launch-timewarning',
          ok: 'launch-start_assess',
          action: () => this.reallyStartAssess()
        };
      }
    },
    teacherPreviewAll () {
      actions.startAssess(false, '', [], null, true);
    },
    reallyStartAssess () {
      const pwval = this.password;
      this.password = '';
      // if we got back here after starting practice, resume in practice mode
      actions.startAssess(!!this.aInfo.in_practice, pwval, this.newGroupMembers);
    },
    endAssess () {
      actions.endAssess();
    },
    doReset () {
      if (this.aInfo.standalone) {
        store.confirmObj = {
          body: 'launch-resetconfirm',
          ok: 'launch-doreset',
          action: () => actions.loadAssessData(null, true)
        };
      } else {
        actions.loadAssessData(null, true);
      }
    },
    updateNewGroup (newMembers) {
      this.newGroupMembers = newMembers;
    },
    exitAssess () {
      window.location = window.exiturl;
    },
    showUserPrefs () {
      window.GB_show(
        this.$t('lti-userprefs'),
        store.APIbase + '../admin/ltiuserprefs.php?' +
          (window.basicApp ? 'public=1' : 'cid=' + store.cid) + '&greybox=true',
        800, 'auto', true, 0, 0,
        { label: 'Update Info', func: 'doSubmit' }
      );
    }
  },
  mounted () {
    if (this.aInfo.displaymethod === 'livepoll') {
      // inject socket javascript
      var script = document.createElement('script');
      script.src = 'https://' + this.aInfo.livepoll_server + '/socket.io/socket.io.js';
      document.getElementsByTagName('head')[0].appendChild(script);
    } else if (this.aInfo.displaymethod === 'video_cued' && !window.YT) {
      const tag = document.createElement('script');
      tag.id = 'yt_player_api';
      tag.src = 'https://www.youtube.com/player_api';
      document.head.appendChild(tag);
    }
    setTimeout(window.drawPics, 50);
    if (this.$refs.summary) {
      window.rendermathnode(this.$refs.summary);
      window.initlinkmarkup(this.$refs.summary);
    }
  }
};
</script>

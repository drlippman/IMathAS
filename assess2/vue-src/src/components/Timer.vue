<template>
  <button type="button" class="plain" id="timerbox" @click="toggleShow">
    <icons name="timer" size="small" />
    <span
      v-if="open"
      :class = "{noticetext: hours === 0 && 60*minutes+seconds < warningTime}"
    >
      {{ timeString }}
    </span>
    <icons v-if="open" name="close" size="small" color="subdued" />
    <span v-else class="sronly">
      {{ $t('timer-show') }}
    </span>
  </button>
</template>

<script>
import Icons from '@/components/widgets/Icons.vue';

export default {
  name: 'Timer',
  props: ['end', 'total', 'grace'],
  components: {
    Icons
  },
  data: function () {
    return {
      hours: 0,
      minutes: 0,
      seconds: 0,
      timeString: '',
      interval: null,
      open: true,
      gaveWarning: false,
      lastAnnounceMark: null,
      inOvertime: false,
      initAnnounceTimeout: null
    };
  },
  created () {
    this.updateTimer();
    this.interval = setInterval(this.updateTimer, 1000);
    // announce the starting time remaining. Delayed slightly so the live
    // region update isn't lost while the screenreader processes page load.
    this.initAnnounceTimeout = setTimeout(() => {
      const remainingSec = 3600 * this.hours + 60 * this.minutes + this.seconds;
      if (remainingSec > 0) {
        // round to the nearest minute unless under a minute. Nearest rather
        // than down, since the page load and this delay will have already
        // eaten a second or two (so a 6 min limit would otherwise say 5).
        this.announce(remainingSec < 60 ? remainingSec : Math.round(remainingSec / 60) * 60,
          this.inOvertime);
      }
    }, 1000);
  },
  mounted () {
    var s = window.$('#timerbox');
    var pos = s.offset();
    window.$(window).scroll(function () {
      var windowpos = window.$(window).scrollTop();
      if (windowpos >= pos.top) {
        s.addClass('sticky');
      } else {
        s.removeClass('sticky');
      }
    });
  },
  beforeUnmount () {
    clearInterval(this.interval);
    clearTimeout(this.initAnnounceTimeout);
  },
  computed: {
    warningTime () {
      return Math.max(60, Math.min(0.05 * this.total, 300));
    }
  },
  methods: {
    updateTimer: function () {
      const now = new Date().getTime();
      this.timeString = '';
      let remaining = Math.max(0, this.end - now);
      this.inOvertime = false;
      if (remaining === 0 && this.grace > 0) {
        remaining = Math.max(0, this.grace - now);
        this.timeString += this.$t('timer-overtime') + ' ';
        this.inOvertime = true;
      }
      this.checkAnnounce(remaining, this.inOvertime);
      if (!this.gaveWarning && remaining < this.warningTime * 1000) {
        this.open = true;
        this.gaveWarning = true;
      }
      // round up to the second, as is usual for a countdown: shows the full
      // time at start, and only reaches 0:00 when time is actually up
      const totalSec = Math.round(remaining / 1000);
      this.hours = Math.floor(totalSec / 3600);
      this.minutes = Math.floor((totalSec % 3600) / 60);
      this.seconds = totalSec % 60;
      if (this.hours === 0 && this.minutes < 5) {
        this.timeString += this.hours > 0 ? this.hours + ':' : '';
        this.timeString += (this.minutes < 10 ? '0' : '') + this.minutes + ':';
        this.timeString += (this.seconds < 10 ? '0' : '') + this.seconds;
      } else {
        this.timeString += this.hours > 0 ? this.hours + this.$t('timer-hrs', {n: this.hours}) : '';
        this.timeString += this.minutes > 0 ? this.minutes + this.$t('timer-min', {n: this.minutes}) : '';
      }
    },
    // Screenreader announcements every 30 minutes remaining, then at 5 and 1 min.
    // The "mark" is the smallest announcement point at or above the remaining
    // time; we announce when it drops to a lower mark.
    checkAnnounce: function (remaining, inOvertime) {
      const remainingSec = remaining / 1000;
      let mark;
      if (remainingSec <= 60) {
        mark = 60;
      } else if (remainingSec <= 300) {
        mark = 300;
      } else {
        mark = Math.ceil(remainingSec / 1800) * 1800;
      }
      if (this.lastAnnounceMark !== null && mark < this.lastAnnounceMark &&
        remaining > 0
      ) {
        this.announce(mark, inOvertime);
      }
      this.lastAnnounceMark = mark;
    },
    announce: function (secs, inOvertime) {
      const el = document.getElementById('statusmsg');
      if (!el) {
        return;
      }
      const hrs = Math.floor(secs / 3600);
      const mins = Math.floor((secs % 3600) / 60);
      const s = Math.floor(secs % 60);
      const parts = [];
      if (hrs > 0) {
        parts.push(this.$t('hours', { n: hrs }));
      }
      if (mins > 0) {
        parts.push(this.$t('minutes', { n: mins }));
      }
      if (s > 0) {
        parts.push(this.$t('seconds', { n: s }));
      }
      let msg = this.$t('timer-sr-remaining', { time: parts.join(' ') });
      if (inOvertime) {
        msg = this.$t('timer-overtime') + ': ' + msg;
      }
      el.textContent = msg;
    },
    toggleShow: function () {
      this.open = !this.open;
    }
  }
};
</script>

<style>
#timerbox span {
  margin-left: 4px;
}
#timerbox {
  border: 1px solid #ccc;
  padding: 5px;
  cursor: pointer;
}
#timerbox.sticky {
  position: fixed;
  top: 0px;
  right: 0px;
  padding: 5px;
  display: block;
  background-color: #fff;
  z-index: 10;
}
</style>

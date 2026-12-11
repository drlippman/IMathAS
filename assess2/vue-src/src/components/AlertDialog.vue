<template>
  <div class="fullwrap">
    <div class="dialog-overlay">
      <div class="dialog" ref="dialog">
        <div class="pane-header flexrow">
          <div style="flex-grow: 1">
            <icons name="alert" />
            {{ $t('icons-alert') }}
          </div>
        </div>
        <div class="pane-body" role="alert">
          {{ $t('error-' + msg) }}
        </div>
      </div>
    </div>
  </div>
</template>

<script>
/*
Status message for actions that proceed on their own (e.g. auto-submit
    when time is up), so there's nothing to dismiss. Same layout as
    ErrorDialog, but not a modal dialog: no close button and no focus move,
    so the screenreader announces it once via role="alert" instead of once
    for the alert and again for the focus landing inside it.
*/
import Icons from '@/components/widgets/Icons.vue';

export default {
  name: 'AlertDialog',
  props: ['msg', 'lastpos'],
  components: {
    Icons
  },
  mounted () {
    // on very tall (iframe-resized) pages, position near the last interaction
    // like ErrorDialog does
    const lastHeight = this.lastpos || null;
    if (window.innerHeight > 2000 && lastHeight !== null) {
      this.$refs.dialog.style.top = Math.max(20, lastHeight - this.$refs.dialog.offsetHeight) + 'px';
    }
  }
};
</script>

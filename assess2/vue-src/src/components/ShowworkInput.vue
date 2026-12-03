<template>
  <div class="showworkwrap">
    <div v-if="worktype === 0">
      {{ $t("question-showwork") }}
      <textarea
        :id="computedId"
        ref="inbox"
        class="fbbox swbox"
        :rows="rows"
        :aria-label="$t('question-showwork_n', {n: qn+1})"
      ></textarea>
    </div>
    <div v-else class="feedbackwrap">
      {{ $t("question-uploadwork") }}
      <ul class="nomark">
        <li v-for="(file,index) in filelist" :key="index">
          <a :href="file" class="attach" target="_blank">{{ file.split('/').pop() }}</a>
          <button @click="removeFile(index)">
            {{ $t('group-remove') }}
          </button>
        </li>
        <li>
          <input type="file" ref="fileinput" @change="uploadFile" />
          <span class="noticetext" v-if="uploading === 2">
            {{ $t('question-prep-upload') }}
          </span>
          <span class="noticetext" v-if="uploading === 1">
            {{ $t('question-uploading') }}
          </span>
        </li>
      </ul>
      <div>

      </div>
    </div>
  </div>
</template>

<style>
.showworkwrap {
  max-width: 700px;
}
</style>
<script>
import { store, actions } from '@/basicstore';
import { sandboxAjax } from '@/sandboxRpc';

export default {
  name: 'ShowworkInput',
  props: {
    id: { default: null },
    qn: { default: null },
    value: { default: '' },
    rows: { default: 2 },
    active: { default: true }
  },
  data: function () {
    return {
      objTinymce: null,
      filelist: [],
      uploading: 0
    };
  },
  computed: {
    computedId: function () {
      if (this.id === 'editor' || this.id === '' || this.id === null) {
        return 'editor-' + this.guidGenerator(); // put default value on computedId
      } else {
        return this.id;
      }
    },
    worktype: function () {
      return (store.assessInfo.showworktype === 4) ? 1 : 0;
    }
  },
  mounted: function () {
    if (this.worktype === 0) {
      this.$refs.inbox.innerHTML = this.value;
    }
    if (this.active) {
      this.initEditor();
    }
  },
  updated: function () {
    if (this.active && this.worktype === 0 && this.objTinymce === null) {
      this.initEditor();
    }
  },
  methods: {
    guidGenerator: function () {
      function s4 () {
        return Math.random().toString(36).substr(2, 9);
      }
      return 'ed-' + s4() + '-' + s4();
    },
    initEditor () {
      var component = this;
      if (this.worktype === 1) {
        window.$(this.$refs.fileinput).on('focus', function (e) {
          component.$emit('focus', true);
        });
        this.updateFilelist(this.value);
        this.objTinymce = { value: this.value };
      } else if (window.tinymce) {
        window.initeditor('exact', this.computedId, null, false, function (ed) {
          ed.on('input change keyup undo redo', function (e) {
            component.updateValue(ed.getContent());
          }).on('blur', function (e) {
            component.$emit('blur', true);
          }).on('focus', function (e) {
            component.$emit('focus', true);
          });
          component.objTinymce = ed;
        });
      } else {
        window.$(this.$refs.inbox).on('focus', function (e) {
          component.$emit('focus', true);
        }).on('blur', function (e) {
          component.$emit('blur', true);
        }).on('input change keyup undo redo', function (e) {
          component.updateValue(e.target.value);
        });
        component.objTinymce = this.$refs.inbox;
      }
    },
    updateFilelist: function (value) {
      // Parse (inert document) rather than regex-scrape, so attribute values
      // come back entity-decoded: stored URLs are HTML-escaped (&amp;), and
      // binding the raw text to :href would send a literal "&amp;" in the
      // query string (getfile.php then sees no s/k params and 403s).
      const doc = new DOMParser().parseFromString(value || '', 'text/html');
      this.filelist = Array.from(doc.querySelectorAll('a[href], img[src]'),
        el => el.getAttribute(el.tagName === 'IMG' ? 'src' : 'href'));
    },
    escapeHtml: function (str) {
      return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;')
        .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    },
    updateValue: function (value) {
      if (value.length > 30000) {
        value = value.substr(0, 30000);
      }
      this.$emit('input', value);
    },
    focus: function () {
      this.objTinymce.focus();
    },
    uploadFile: function () {
      this.uploading = 2;
      window.doImageUploadResize(this.$refs.fileinput, (el) => {
        if (!el.files || el.files.length === 0) {
          actions.handleError('file_error_cant_read');
          this.$refs.fileinput.value = '';
          return;
        }
        if (el.files[0].size > 15000 * 1024) {
          actions.handleError('file_toolarge');
          this.$refs.fileinput.value = '';
          return;
        }

        const data = new FormData();
        data.append('type', 'attach');
        data.append('file', el.files[0]);
        // token putting the upload in the locked per-assessment folder
        if (window.editorUploadCtx && window.editorUploadCtx['*']) {
          data.append('ctx', window.editorUploadCtx['*']);
        }
        this.uploading = 1;
        sandboxAjax('uploadfile', {
          url: store.APIbase + '../tinymce8/upload_handler.php',
          type: 'POST',
          data: data
        })
          .done(response => {
            if (response.location) {
              this.filelist.push(response.location);
              this.updateValueFromFilelist();
            } else {
              actions.handleError('file_upload_error');
            }
          })
          .fail(response => {
            const message = response.responseJSON?.error   // if the PHP sends JSON
                            || response.responseText       // plain-text body fallback
                            || response.statusText;
            if (message) {
              actions.handleError({title: this.$t('error-file_upload_error'), msg: message});
            } else {
              actions.handleError('file_upload_error');
            }
          })
          .always(() => {
            this.$refs.fileinput.value = null;
            this.uploading = 0;
          });
      });
    },
    removeFile: function (index) {
      store.confirmObj = {
        body: 'work-remove',
        action: () => {
          const todel = this.filelist[index];
          this.filelist.splice(index, 1);
          this.updateValueFromFilelist();
          // actually delete file, if possible
          sandboxAjax('uploadfile', {
            url: store.APIbase + '../tinymce8/upload_handler.php',
            type: 'POST',
            data: { remove: todel, ctx: (window.editorUploadCtx && window.editorUploadCtx['*']) || '' }
          });
        }
      };
    },
    updateValueFromFilelist: function () {
      let out = '';
      if (this.filelist.length > 0) {
        out += '<ul class="nomark">';
        for (let i = 0; i < this.filelist.length; i++) {
          out += '<li><a href="' + this.escapeHtml(this.filelist[i]) + '" class="attach" target="_blank">' +
            this.escapeHtml(this.filelist[i].split('/').pop()) + '</a></li>';
        }
        out += '</ul>';
      }
      this.objTinymce.value = out;
      this.$emit('input', out);
      this.$emit('blur', out); // this triggers autosave
    }
  },
  watch: {
    active: function (newValue, oldValue) {
      if (newValue === true && this.objTinymce === null) {
        this.initEditor();
      }
    },
    value: function (newValue, oldValue) {
      if (typeof newValue !== 'string') {
        // handle null and undefined
        newValue = '';
      }
      // if v-model content change programmability
      if (this.worktype === 1) {
        if (newValue !== this.objTinymce.value) {
          this.updateFilelist(newValue);
        }
      } else if (window.tinymce) {
        if (newValue !== this.objTinymce.getContent()) {
          this.objTinymce.setContent(newValue);
        }
      } else {
        if (newValue !== this.objTinymce.value) {
          this.objTinymce.value = newValue;
        }
      }
    }
  }
};
</script>

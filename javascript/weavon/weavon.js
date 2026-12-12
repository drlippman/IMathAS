// The ES module wrapper of the Weavon WebAssembly module.
//
// It needs no npm package. It uses only `WebAssembly`, `TextEncoder` and
// `TextDecoder`, so it runs in browsers, Node.js, Deno and Bun.
//
//   import { createWeavon } from "./weavon.mjs";
//   const weavon = await createWeavon(fetch("weavon_wasm.wasm"));
//   const html = weavon.convert({ input: "*hi*", to: "html" });
//
// Each call copies the request into linear memory, runs the operation and
// copies the result out. A `try ... finally` block frees each buffer, also
// when an operation fails.

/** The result codes of the module. */
export const ResultCode = Object.freeze({
  OK: 0,
  INVALID_ARG: 1,
  CONVERT: 2,
  PANIC: 3,
  UTF8: 4,
  CANCELLED: 5,
  TIMEOUT: 6,
});

/** The largest single input document plus media in bytes (16 MiB). */
export const MAX_INPUT_BYTES = 16 * 1024 * 1024;

/**
 * The largest serialized JSON request buffer in bytes that the module allocates
 * (32 MiB). This leaves headroom for base64 expansion or two diff inputs, but
 * two 16 MiB diff inputs exceed 32 MiB once JSON-encoded, so the combined
 * encoded request must stay within 32 MiB.
 */
export const MAX_REQUEST_BYTES = MAX_INPUT_BYTES * 2;

/** An error of the module. `code` is one of the `ResultCode` values. */
export class WeavonError extends Error {
  constructor(message, code, options) {
    super(message, options);
    this.name = "WeavonError";
    this.code = code;
  }
}

const REQUIRED_EXPORTS = [
  "memory",
  "weavon_wasm_alloc",
  "weavon_wasm_dealloc",
  "weavon_wasm_result_code",
  "weavon_wasm_result_ptr",
  "weavon_wasm_result_len",
  "weavon_wasm_result_free",
  "weavon_wasm_version",
  "weavon_wasm_sniff_format",
  "weavon_wasm_convert",
  "weavon_wasm_diff",
  "weavon_wasm_chunk",
  "weavon_wasm_lint",
];

// The request field of each camel-case option. The wrapper sends other keys
// without a change, so the module rejects a key that it does not know. The
// map has no prototype, so a key such as `toString` is not a field name.
const FIELD_NAMES = Object.freeze(
  Object.assign(Object.create(null), {
    inputBase64: "input_base64",
    compatMode: "compat_mode",
    htmlMathMethod: "html_math_method",
    sourceDateEpoch: "source_date_epoch",
    pdfEngine: "pdf_engine",
    mainContent: "main_content",
    baseUrl: "base_url",
    tableOfContents: "table_of_contents",
    tocDepth: "toc_depth",
    numberSections: "number_sections",
    numberOffset: "number_offset",
    shiftHeadingLevelBy: "shift_heading_level_by",
    tabStop: "tab_stop",
    stripComments: "strip_comments",
    preserveTabs: "preserve_tabs",
    highlightStyle: "highlight_style",
    syntaxHighlighting: "syntax_highlighting",
    defaultImageExtension: "default_image_extension",
    sectionDivs: "section_divs",
    emailObfuscation: "email_obfuscation",
    idPrefix: "id_prefix",
    identifierPrefix: "identifier_prefix",
    titlePrefix: "title_prefix",
    topLevelDivision: "top_level_division",
    referenceLinks: "reference_links",
    referenceLocation: "reference_location",
    setextHeaders: "setext_headers",
    htmlQTags: "html_q_tags",
    slideLevel: "slide_level",
    listOfFigures: "list_of_figures",
    listOfTables: "list_of_tables",
    trackChanges: "track_changes",
    indentedCodeClasses: "indented_code_classes",
    citeMethod: "cite_method",
    listTables: "list_tables",
    figureCaptionPosition: "figure_caption_position",
    tableCaptionPosition: "table_caption_position",
    maxTokens: "max_tokens",
    overlapTokens: "overlap_tokens",
  }),
);

// The diff formats with binary output.
const BINARY_DIFF_FORMATS = new Set(["pdf", "docx"]);

const encoder = new TextEncoder();
const textDecoder = new TextDecoder("utf-8");
const strictDecoder = new TextDecoder("utf-8", { fatal: true });

/**
 * Loads the module and returns a `WeavonWasm` instance.
 *
 * `source` is the bytes of the `.wasm` file (an `ArrayBuffer`, a typed
 * array or a `DataView`), a compiled `WebAssembly.Module`, a `Response`, or
 * a promise of a `Response`.
 */
export async function createWeavon(source) {
  const module = await compileModule(await source);
  const instance = await WebAssembly.instantiate(module, placeholderImports(module));
  return new WeavonWasm(instance);
}

async function compileModule(source) {
  if (source instanceof WebAssembly.Module) {
    return source;
  }
  if (typeof Response !== "undefined" && source instanceof Response) {
    if (!source.ok) {
      throw new WeavonError(`could not load the module: HTTP status ${source.status}.`, ResultCode.INVALID_ARG);
    }
    if (typeof WebAssembly.compileStreaming === "function") {
      try {
        return await WebAssembly.compileStreaming(source.clone());
      } catch (error) {
        // A server without the `application/wasm` type: read the bytes.
        if (!(error instanceof TypeError)) {
          throw error;
        }
      }
    }
    return WebAssembly.compile(await source.arrayBuffer());
  }
  if (source instanceof ArrayBuffer || ArrayBuffer.isView(source)) {
    return WebAssembly.compile(source);
  }
  throw new WeavonError(
    "createWeavon needs the bytes of the .wasm file, a WebAssembly.Module or a Response.",
    ResultCode.INVALID_ARG,
  );
}

// The Rust dependency graph links some `wasm-bindgen` symbols that the
// operations never call. Each one gets a function that throws, so the module
// instantiates without the `wasm-bindgen` glue code.
function placeholderImports(module) {
  const imports = {};
  for (const { module: name, name: field, kind } of WebAssembly.Module.imports(module)) {
    if (kind !== "function" || !name.startsWith("__wbindgen")) {
      throw new WeavonError(
        `the module needs the import ${name}.${field}, and weavon.mjs does not have it.`,
        ResultCode.INVALID_ARG,
      );
    }
    imports[name] ??= {};
    imports[name][field] = () => {
      throw new WeavonError(`the module called ${name}.${field}, which is not available.`, ResultCode.PANIC);
    };
  }
  return imports;
}

/** Returns the bytes of a string or binary input. */
function toBytes(input, name) {
  if (typeof input === "string") {
    return encoder.encode(input);
  }
  if (input instanceof Uint8Array) {
    return input;
  }
  if (input instanceof ArrayBuffer) {
    return new Uint8Array(input);
  }
  if (ArrayBuffer.isView(input)) {
    return new Uint8Array(input.buffer, input.byteOffset, input.byteLength);
  }
  throw new WeavonError(`${name} must be a string, an ArrayBuffer or a typed array.`, ResultCode.INVALID_ARG);
}

/** Returns `true` for binary data: an `ArrayBuffer` or a typed array. */
function isBinary(value) {
  return value instanceof ArrayBuffer || ArrayBuffer.isView(value);
}

/** Encodes bytes as standard base64. */
function base64(value) {
  const bytes = toBytes(value, "binary data");
  if (typeof globalThis.Buffer === "function") {
    return globalThis.Buffer.from(bytes.buffer, bytes.byteOffset, bytes.byteLength).toString("base64");
  }
  let binary = "";
  const step = 0x8000;
  for (let start = 0; start < bytes.length; start += step) {
    binary += String.fromCharCode.apply(null, bytes.subarray(start, start + step));
  }
  return btoa(binary);
}

/** Decodes standard base64 text into a `Uint8Array`. */
function decodeBase64(text) {
  if (typeof globalThis.Buffer === "function") {
    const buf = globalThis.Buffer.from(text, "base64");
    return new Uint8Array(buf.buffer, buf.byteOffset, buf.byteLength);
  }
  const binary = atob(text);
  const bytes = new Uint8Array(binary.length);
  for (let i = 0; i < binary.length; i += 1) {
    bytes[i] = binary.charCodeAt(i);
  }
  return bytes;
}

// Mutually exclusive request fields that map to the same underlying option.
const EXCLUSIVE_FIELDS = Object.freeze([
  ["compat", "compat_mode"],
  ["math", "html_math_method"],
  ["toc", "table_of_contents"],
  ["highlight_style", "syntax_highlighting"],
  ["id_prefix", "identifier_prefix"],
]);

/**
 * Makes the JSON request of an operation. Binary `input` becomes
 * `input_base64`, and binary `media` values become base64 text. Two options
 * for one request field, such as `maxTokens` and `max_tokens`, are an error.
 */
function requestBytes(options) {
  if (options === null || typeof options !== "object" || Array.isArray(options)) {
    throw new WeavonError("the options must be an object.", ResultCode.INVALID_ARG);
  }
  // The request has no prototype, so a `__proto__` key is a plain field.
  const request = Object.create(null);
  const keyByField = Object.create(null);
  for (const [key, value] of Object.entries(options)) {
    if (value === undefined) {
      continue;
    }
    let field = Object.hasOwn(FIELD_NAMES, key) ? FIELD_NAMES[key] : key;
    let sent = value;
    if (key === "input" && isBinary(value)) {
      field = "input_base64";
      sent = base64(value);
    } else if (key === "media" && value !== null && typeof value === "object") {
      if (Array.isArray(value) || isBinary(value)) {
        throw new WeavonError(
          "the media option must be an object that maps paths to files.",
          ResultCode.INVALID_ARG,
        );
      }
      sent = Object.fromEntries(
        Object.entries(value).map(([path, file]) => [path, isBinary(file) ? base64(file) : file]),
      );
    }
    if (Object.hasOwn(request, field)) {
      const message = field === "input_base64"
        ? "give input or inputBase64, not both."
        : `the options give the request field "${field}" two times.`;
      throw new WeavonError(message, ResultCode.INVALID_ARG);
    }
    request[field] = sent;
    keyByField[field] = key;
  }
  for (const [firstField, secondField] of EXCLUSIVE_FIELDS) {
    if (Object.hasOwn(request, firstField) && Object.hasOwn(request, secondField)) {
      throw new WeavonError(
        `give ${keyByField[firstField]} or ${keyByField[secondField]}, not both.`,
        ResultCode.INVALID_ARG,
      );
    }
  }
  return encoder.encode(JSON.stringify(request));
}

/** One loaded Weavon module. Make it with `createWeavon`. */
export class WeavonWasm {
  #exports;
  #failure = null;

  constructor(instance) {
    const exports = instance.exports;
    for (const name of REQUIRED_EXPORTS) {
      if (!(name in exports)) {
        throw new WeavonError(`the module has no export ${name}.`, ResultCode.INVALID_ARG);
      }
    }
    this.#exports = exports;
  }

  /** Returns the version, the Pandoc version and the Cargo features. */
  version() {
    return JSON.parse(textDecoder.decode(this.#call("weavon_wasm_version")));
  }

  /**
   * Returns the detected input format of the bytes, or `null` when no format
   * signature matches (plain text and Markdown return `null`; `convert` defaults
   * to `"markdown"`).
   */
  sniffFormat(input) {
    const bytes = toBytes(input, "input");
    if (bytes.length > MAX_INPUT_BYTES) {
      throw new WeavonError(
        `input is larger than the limit of ${MAX_INPUT_BYTES} bytes.`,
        ResultCode.INVALID_ARG,
      );
    }
    return JSON.parse(textDecoder.decode(this.#call("weavon_wasm_sniff_format", bytes))).format;
  }

  /** Converts a document and returns the output text. Use `convertBytes` for binary output. */
  convert(options) {
    const bytes = this.convertBytes(options);
    try {
      return strictDecoder.decode(bytes);
    } catch {
      throw new WeavonError(
        `the "${options.to}" output is binary. Use convertBytes for binary output.`,
        ResultCode.INVALID_ARG,
      );
    }
  }

  /** Converts a document and returns the output bytes. */
  convertBytes(options) {
    return this.#call("weavon_wasm_convert", requestBytes(options));
  }

  /**
   * Converts a document and returns `{ output, log }`, where `output` is a
   * string for text formats or a `Uint8Array` for binary formats, and `log` is
   * the Pandoc-compatible structured warning/info log array.
   */
  convertWithLog(options) {
    const text = textDecoder.decode(this.#call("weavon_wasm_convert_with_log", requestBytes(options)));
    const parsed = JSON.parse(text);
    const output =
      typeof parsed.output_base64 === "string" ? decodeBase64(parsed.output_base64) : parsed.output;
    return { output, log: parsed.log };
  }

  /**
   * Converts a document and returns `{ output, log }`, where `output` is always
   * a `Uint8Array` and `log` is the Pandoc-compatible structured log array.
   */
  convertBytesWithLog(options) {
    const { output, log } = this.convertWithLog(options);
    return { output: typeof output === "string" ? encoder.encode(output) : output, log };
  }

  /** Compares two documents. A PDF or DOCX diff gives bytes, other formats give text. */
  diff(options) {
    const bytes = this.#call("weavon_wasm_diff", requestBytes(options));
    return BINARY_DIFF_FORMATS.has(options.to) ? bytes : textDecoder.decode(bytes);
  }

  /** Splits a document into chunks for retrieval. */
  chunk(options) {
    const text = textDecoder.decode(this.#call("weavon_wasm_chunk", requestBytes(options)));
    return text
      .split("\n")
      .filter((line) => line.length > 0)
      .map((line) => JSON.parse(line));
  }

  /** Checks a document. The `human` format gives text, `json` and `sarif` give parsed JSON. */
  lint(options) {
    const text = textDecoder.decode(this.#call("weavon_wasm_lint", requestBytes(options)));
    return options.format === "human" ? text : JSON.parse(text);
  }

  /**
   * Runs one export. It copies `request` into linear memory, calls the
   * export, copies the result out and frees both buffers. A `memory.grow`
   * in the module makes old views of `memory.buffer` empty, so each read
   * makes a new view after the call.
   */
  #call(name, request) {
    if (this.#failure !== null) {
      throw new WeavonError(
        `the module stopped after an internal error (${this.#failure.message}). Make a new instance with createWeavon.`,
        ResultCode.PANIC,
      );
    }
    const exports = this.#exports;
    if (!(name in exports)) {
      throw new WeavonError(`the module has no export ${name}.`, ResultCode.INVALID_ARG);
    }
    if (request !== undefined && request.length > MAX_REQUEST_BYTES) {
      throw new WeavonError(
        `the request is larger than the limit of ${MAX_REQUEST_BYTES} bytes.`,
        ResultCode.INVALID_ARG,
      );
    }
    const length = request === undefined ? 0 : request.length;
    let pointer = 0;
    let result = 0;
    try {
      if (length > 0) {
        pointer = this.#guard(() => exports.weavon_wasm_alloc(length)) >>> 0;
        if (pointer === 0) {
          throw new WeavonError(`the module could not allocate ${length} bytes.`, ResultCode.INVALID_ARG);
        }
        new Uint8Array(exports.memory.buffer, pointer, length).set(request);
      }
      result = this.#guard(() =>
        request === undefined ? exports[name]() : exports[name](pointer, length),
      ) >>> 0;
      const { code, data } = this.#guard(() => {
        const code = exports.weavon_wasm_result_code(result);
        const dataPointer = exports.weavon_wasm_result_ptr(result) >>> 0;
        const dataLength = exports.weavon_wasm_result_len(result) >>> 0;
        const data = dataLength === 0
          ? new Uint8Array(0)
          : new Uint8Array(exports.memory.buffer, dataPointer, dataLength).slice();
        return { code, data };
      });
      if (code !== ResultCode.OK) {
        throw new WeavonError(errorMessage(data), code);
      }
      return data;
    } finally {
      // Each cleanup call runs on its own. A failure in one marks the
      // instance as failed, and the error of the operation stays the error
      // that the caller gets.
      if (result !== 0) {
        this.#cleanup(() => exports.weavon_wasm_result_free(result));
      }
      if (pointer !== 0) {
        this.#cleanup(() => exports.weavon_wasm_dealloc(pointer, length));
      }
    }
  }

  /** Runs one cleanup call when the instance has not failed. */
  #cleanup(call) {
    if (this.#failure !== null) {
      return;
    }
    try {
      call();
    } catch (error) {
      this.#failure = error;
    }
  }

  /**
   * Calls into the module. A trap (for example a Rust panic, which aborts on
   * `wasm32-unknown-unknown`) or an exception from a placeholder import can
   * leave the module in a bad state, so the instance refuses later calls.
   */
  #guard(call) {
    try {
      return call();
    } catch (error) {
      this.#failure = error;
      if (error instanceof WeavonError) {
        throw error;
      }
      throw new WeavonError(`Weavon stopped on an internal error: ${error.message}`, ResultCode.PANIC);
    }
  }
}

function errorMessage(data) {
  const text = textDecoder.decode(data);
  try {
    return JSON.parse(text).error ?? text;
  } catch {
    return text;
  }
}

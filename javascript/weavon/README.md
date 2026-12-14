# Weavon (WebAssembly build with DOCX output)

Used by `course/printlayoutword.php` for in-browser HTML to Word conversion.

Weavon (https://github.com/weavon/weavon) is MIT OR Apache-2.0; see `LICENSE-MIT`
and `THIRD_PARTY_NOTICES.md`.

- `weavon_wasm.wasm`: a custom build that adds the `office` feature (DOCX, ODT, RTF)
  to the default Markdown + HTML bundle. The published build doesn't include DOCX.
- `weavon.js`: `crates/weavon-wasm/js/weavon.mjs`, renamed to `.js` so that servers
  without an `.mjs` MIME type still serve it as JavaScript (required by `import()`).

Built from weavon commit d0bd2e2 (v0.3.0, 2026-12-11), Rust 1.99.1 (pinned by the repo):

    rustup target add wasm32-unknown-unknown
    cargo build --locked -p weavon-wasm --features office \
        --target wasm32-unknown-unknown --profile dist-wasm
    cp target/wasm32-unknown-unknown/dist-wasm/weavon_wasm.wasm <here>/weavon_wasm.wasm
    cp crates/weavon-wasm/js/weavon.mjs <here>/weavon.js

The module is about 6.2 MB, or 2.5 MB gzipped. Configure the web server to compress
`.wasm` (type `application/wasm`) to get the smaller download.

When updating, bump the `?v=` in printlayoutword.php so browsers fetch the new copy.

// TinyMCE plugins register against the browser global as their chunks evaluate.
// Load core first when the editor is split out of the application bundle.
export const loadTinyMce = () => import("tinymce/tinymce");

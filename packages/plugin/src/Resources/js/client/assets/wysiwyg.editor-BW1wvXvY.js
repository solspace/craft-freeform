import{G as e,K as t,N as n,P as r}from"./index-9s2xM5DF.js";import{s as i}from"./react-spring_web.modern-BTe0qBfB.js";import{n as a,t as o}from"./table-DXOK6-br.js";import{l as s,u as c}from"./variables-CWj7L99n.js";var l=`
  html {
    background: var(--ff-editor-surface);
  }

  body {
    box-sizing: border-box;
    min-height: 100vh;
    margin: 0;
    padding: 12px 16px;
    background: transparent;
    color: var(--ff-editor-text);
  }

  body > :first-child { margin-block-start: 0; }
  body > :last-child { margin-block-end: 0; }
  a { color: var(--ff-editor-link); }

  html[data-theme="dark"] :is(code, pre) {
    color: inherit;
    background: var(--ff-editor-inset) !important;
    border-color: var(--ff-editor-border);
  }
`,u=e=>{e.on(`init`,()=>{let t=e.getDoc().documentElement,i=()=>{let e=n(),r=getComputedStyle(document.documentElement);t.dataset.theme=e,t.style.colorScheme=e,t.style.setProperty(`--ff-editor-surface`,r.getPropertyValue(`--c-surface-default`)),t.style.setProperty(`--ff-editor-text`,r.getPropertyValue(`--c-text-default`)),t.style.setProperty(`--ff-editor-link`,r.getPropertyValue(`--c-color-accent-on-quiet`)),t.style.setProperty(`--ff-editor-inset`,r.getPropertyValue(`--c-color-neutral-fill-quiet`)),t.style.setProperty(`--ff-editor-border`,r.getPropertyValue(`--c-color-neutral-border-quiet`))};i(),e.on(`remove`,r(i))})},d=s.div`
  height: ${({$fullHeight:e})=>e?`100%`:`auto`};
  min-height: 0;

  .tox .tox-edit-area__iframe {
    background: var(--c-surface-default);
  }
`,f=c(),p=({value:n,menu:r,statusbar:s,toolbar:c,updateValue:p,fullHeight:h=!1})=>{let{metadata:{tinymce:{stylesPath:g,..._}}}=i;return(0,f.jsx)(t,{children:(0,f.jsx)(e,{children:(0,f.jsx)(d,{className:`ff-tinymce-editor`,$fullHeight:h,children:(0,f.jsx)(o,{init:{..._,color_map:a(),...h?{height:`100%`,resize:!1}:{},menubar:r,statusbar:s,promotion:!1,content_css:g,content_style:l,setup:u,relative_urls:!1,remove_script_host:!1},value:n,onEditorChange:p,plugins:m,toolbar:c,licenseKey:`gpl`})})})})},m=[`autolink`,`code`,`codesample`,`image`,`link`,`lists`,`media`,`searchreplace`,`table`];export{p as WysiwygEditor};
import{G as e,M as t,W as n,j as r}from"./index-z7vQ1teO.js";import{s as i}from"./react-spring_web.modern-BTe0qBfB.js";import{n as a,t as o}from"./table-Bfit6hWD.js";import{l as s,u as c}from"./variables-CWj7L99n.js";var l=`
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
`,u=e=>{e.on(`init`,()=>{let n=e.getDoc().documentElement,i=()=>{let e=r(),t=getComputedStyle(document.documentElement);n.dataset.theme=e,n.style.colorScheme=e,n.style.setProperty(`--ff-editor-surface`,t.getPropertyValue(`--c-surface-default`)),n.style.setProperty(`--ff-editor-text`,t.getPropertyValue(`--c-text-default`)),n.style.setProperty(`--ff-editor-link`,t.getPropertyValue(`--c-color-accent-on-quiet`)),n.style.setProperty(`--ff-editor-inset`,t.getPropertyValue(`--c-color-neutral-fill-quiet`)),n.style.setProperty(`--ff-editor-border`,t.getPropertyValue(`--c-color-neutral-border-quiet`))};i(),e.on(`remove`,t(i))})},d=s.div`
  height: ${({$fullHeight:e})=>e?`100%`:`auto`};
  min-height: 0;

  .tox .tox-edit-area__iframe {
    background: var(--c-surface-default);
  }
`,f=c(),p=({value:t,menu:r,statusbar:s,toolbar:c,updateValue:p,fullHeight:h=!1})=>{let{metadata:{tinymce:{stylesPath:g,..._}}}=i;return(0,f.jsx)(e,{children:(0,f.jsx)(n,{children:(0,f.jsx)(d,{className:`ff-tinymce-editor`,$fullHeight:h,children:(0,f.jsx)(o,{init:{..._,color_map:a(),...h?{height:`100%`,resize:!1}:{},menubar:r,statusbar:s,promotion:!1,content_css:g,content_style:l,setup:u,relative_urls:!1,remove_script_host:!1},value:t,onEditorChange:p,plugins:m,toolbar:c,licenseKey:`gpl`})})})})},m=[`autolink`,`code`,`codesample`,`image`,`link`,`lists`,`media`,`searchreplace`,`table`];export{p as WysiwygEditor};
import{G as e,M as t,N as n,W as r}from"./index-EXTz5_kh.js";import{s as i}from"./react-spring_web.modern-BTe0qBfB.js";import{n as a,t as o}from"./table-BqvMPqd7.js";import{l as s,u as c}from"./variables-CWj7L99n.js";var l=`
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
`,u=e=>{e.on(`init`,()=>{let r=e.getDoc().documentElement,i=()=>{let e=t(),n=getComputedStyle(document.documentElement);r.dataset.theme=e,r.style.colorScheme=e,r.style.setProperty(`--ff-editor-surface`,n.getPropertyValue(`--c-surface-default`)),r.style.setProperty(`--ff-editor-text`,n.getPropertyValue(`--c-text-default`)),r.style.setProperty(`--ff-editor-link`,n.getPropertyValue(`--c-color-accent-on-quiet`)),r.style.setProperty(`--ff-editor-inset`,n.getPropertyValue(`--c-color-neutral-fill-quiet`)),r.style.setProperty(`--ff-editor-border`,n.getPropertyValue(`--c-color-neutral-border-quiet`))};i(),e.on(`remove`,n(i))})},d=s.div`
  height: ${({$fullHeight:e})=>e?`100%`:`auto`};
  min-height: 0;

  .tox .tox-edit-area__iframe {
    background: var(--c-surface-default);
  }
`,f=c(),p=({value:t,menu:n,statusbar:s,toolbar:c,updateValue:p,fullHeight:h=!1})=>{let{metadata:{tinymce:{stylesPath:g,..._}}}=i;return(0,f.jsx)(e,{children:(0,f.jsx)(r,{children:(0,f.jsx)(d,{className:`ff-tinymce-editor`,$fullHeight:h,children:(0,f.jsx)(o,{init:{..._,color_map:a(),...h?{height:`100%`,resize:!1}:{},menubar:n,statusbar:s,promotion:!1,content_css:g,content_style:l,setup:u,relative_urls:!1,remove_script_host:!1},value:t,onEditorChange:p,plugins:m,toolbar:c,licenseKey:`gpl`})})})})},m=[`autolink`,`code`,`codesample`,`image`,`link`,`lists`,`media`,`searchreplace`,`table`];export{p as WysiwygEditor};
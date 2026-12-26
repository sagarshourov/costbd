import {readFileSync,writeFileSync,cpSync,mkdirSync,rmSync} from 'node:fs'
import {render} from './dist/server/entry-server.js'
import {policyPaths,policyProps} from './policy.mjs'
import {head,safeJson} from './seo.mjs'
const html=readFileSync('dist/index.html','utf8').replace('</head>','<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-1907234607065928" crossorigin="anonymous"></script></head>')
const loading=readFileSync('loading.html','utf8')
rmSync('public_html',{recursive:true,force:true})
mkdirSync('public_html')
cpSync('dist','public_html',{recursive:true,filter:p=>p!=='dist/server'})
cpSync('shared','public_html',{recursive:true})
writeFileSync('public_html/index.html',html.replace('<!--meta-->','<title>CostBD | Compare prices in Bangladesh</title>').replace('<!--app-->',loading+'<noscript>Enable JavaScript to browse CostBD.</noscript>'))
for(const path of policyPaths){
 const props=policyProps(path)
 writeFileSync('public_html'+path+'.html',html.replace('<!--meta-->',()=>head(props,'https://costbd.com')).replace('<!--app-->',()=>render(props)).replace('<!--data-->',()=>'<script type="application/json" id="data">'+safeJson(props)+'</script>'))
}

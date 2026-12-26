export const policyPaths=['/privacy-policy','/terms-of-service']
export function policyProps(path,lang='en'){
 const privacy=path===policyPaths[0]
 const heading=privacy?'Privacy Policy':'Terms of Service'
 return {path,canonical:path,lang,heading,legal:true,menu:{categories:[],stores:[]},params:{},
 title:heading+' | CostBD',description:privacy?'How CostBD handles accounts, Google sign-in, price alerts, orders and privacy requests.':'Terms for comparing prices, buying products and listing offers on CostBD.'}
}

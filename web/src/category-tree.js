export function categoryTree(rows = []) {
  const map = new Map(rows.map(row => [row.id, {...row, children:[]}]))
  const roots = []
  for (const node of map.values()) {
    const parent = map.get(node.parent_id)
    if (parent) parent.children.push(node)
    else roots.push(node)
  }
  const flat=[]
  function visit(node, ancestors) {
    node.ancestors=ancestors
    node.path=[...ancestors.map(p=>p.name),node.name].join(' › ')
    flat.push(node)
    node.children.forEach(child=>visit(child,[...ancestors,{id:node.id,name:node.name,slug:node.slug}]))
    node.height=Math.max(0,...node.children.map(child=>1+child.height))
  }
  roots.forEach(root=>visit(root,[]))
  return {roots,flat}
}

export function validParents(rows, id) {
  const {flat}=categoryTree(rows)
  const height=flat.find(n=>n.id===id)?.height || 0
  return flat.filter(n=>n.id!==id && !n.ancestors.some(a=>a.id===id) && n.ancestors.length+height<2)
}

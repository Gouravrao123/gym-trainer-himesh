const c = document.getElementById('chart');
if (c && window.Chart) {
  const p = JSON.parse(c.dataset.points);
  new Chart(c, {type:'line', data:{labels:p.map(x=>x.d), datasets:[{label:'Weight (kg)', data:p.map(x=>+x.w), borderColor:'#c6ff4d'}]},
    options:{animation:!matchMedia('(prefers-reduced-motion: reduce)').matches}});
}

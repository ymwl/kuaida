/*
 * 图表配置文件
 * */


//图表类型配置：顺序就是对话框里缩略图的顺序，最后一项固定是饼图（charts.js 用 length-1 判断）
//图表用 ECharts 渲染，这里的值对应 charts.js 里的 buildChartOption() 分支
var typeConfig = [
    { echarts: 'line' },
    { echarts: 'lineLabel' },
    { echarts: 'area' },
    { echarts: 'bar' },
    { echarts: 'column' },
    { echarts: 'pie' }
];

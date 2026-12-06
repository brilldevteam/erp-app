import React from 'react';
import { LineChart as RechartsLineChart, Line, XAxis, YAxis, CartesianGrid, Tooltip, Legend, ResponsiveContainer } from 'recharts';

interface LineChartProps {
  data: any[];
  dataKey: string;
  xAxisKey: string;
  color?: string;
  type?: 'monotone' | 'linear' | 'step' | 'stepBefore' | 'stepAfter';
  showLegend?: boolean;
  showGrid?: boolean;
  showTooltip?: boolean;
  showDots?: boolean;
  height?: number;
  lines?: Array<{
    dataKey: string;
    color: string;
    name?: string;
    type?: 'monotone' | 'linear' | 'step' | 'stepBefore' | 'stepAfter';
  }>;
  customDots?: boolean;
  strokeWidth?: number;
  yAxisWidth?: number;
}

export const LineChart: React.FC<LineChartProps> = ({
  data,
  dataKey,
  xAxisKey,
  color = '#3b82f6',
  type = 'monotone',
  showLegend = false,
  showGrid = true,
  showTooltip = true,
  showDots = false,
  height = 350,
  lines = [],
  customDots = false,
  strokeWidth = 2,
  yAxisWidth
}) => {
  const isDark = typeof window !== 'undefined' && (document.documentElement.classList.contains('dark') || document.body.classList.contains('dark'));
  const isRTL = typeof window !== 'undefined' && (document.documentElement.dir === 'rtl' || document.body.classList.contains('rtl'));

  const getMaxValue = () => {
    let max = 0;
    data.forEach((item: any) => {
      if (lines.length > 0) {
        lines.forEach((line: any) => {
          const val = parseFloat(item[line.dataKey]) || 0;
          max = Math.max(max, val);
        });
      } else {
        const val = parseFloat(item[dataKey]) || 0;
        max = Math.max(max, val);
      }
    });
    return max;
  };

  const maxValue = getMaxValue();
  const maxValueStr = maxValue.toLocaleString();
  
  let dynamicYAxisWidth = 30;
  if (maxValueStr.length > 6) {
    dynamicYAxisWidth = 15 + (maxValueStr.length - 6) * 5;
    dynamicYAxisWidth = Math.min(dynamicYAxisWidth, 85);
  }
  
  const finalYAxisWidth = yAxisWidth || dynamicYAxisWidth;
  const leftMargin = isRTL ? 20 : finalYAxisWidth;
  const rightMargin = isRTL ? finalYAxisWidth : 20;

  return (
    <ResponsiveContainer width="100%" height={height}>
      <RechartsLineChart data={data} margin={{ left: leftMargin, right: rightMargin, top: 10, bottom: 10 }}>
        {showGrid && <CartesianGrid vertical={false} stroke={isDark ? '#475569' : '#e5e7eb'} />}
        <XAxis 
          dataKey={xAxisKey} 
          tickLine={false} 
          axisLine={false} 
          tickMargin={8} 
          height={45} 
          tick={{ fill: isDark ? '#9ca3af' : '#6b7280', fontSize: 12 }} 
          reversed={isRTL}
        />
        <YAxis 
          tickLine={false} 
          axisLine={false} 
          tickMargin={8} 
          width={finalYAxisWidth} 
          tick={{ fill: isDark ? '#9ca3af' : '#6b7280', fontSize: 12 }} 
          orientation={isRTL ? 'right' : 'left'}
        />
        {showTooltip && (
          <Tooltip 
            contentStyle={{ 
              backgroundColor: isDark ? '#1e293b' : '#ffffff', 
              border: `1px solid ${isDark ? '#475569' : '#e5e7eb'}`, 
              borderRadius: '0.5rem',
              color: isDark ? '#f1f5f9' : '#111827',
              boxShadow: isDark ? '0 10px 15px -3px rgba(0, 0, 0, 0.3)' : '0 10px 15px -3px rgba(0, 0, 0, 0.1)',
              direction: isRTL ? 'rtl' : 'ltr'
            }}
            labelStyle={{ color: isDark ? '#cbd5e1' : '#6b7280', textAlign: isRTL ? 'right' : 'left' }}
          />
        )}
        {showLegend && <Legend wrapperStyle={{ color: isDark ? '#cbd5e1' : '#374151', paddingTop: '20px', direction: isRTL ? 'rtl' : 'ltr' }} />}
        {lines.length > 0 ? lines.map((line) => (
          <Line
            name={line.name || line.dataKey}
            key={line.dataKey}
            type={line.type || type}
            dataKey={line.dataKey}
            stroke={line.color}
            strokeWidth={strokeWidth}
            dot={showDots}
            isAnimationActive={true}
          />
        )) : (
          <Line
            type={type}
            dataKey={dataKey}
            stroke={color}
            strokeWidth={strokeWidth}
            dot={showDots}
            isAnimationActive={true}
          />
        )}
      </RechartsLineChart>
    </ResponsiveContainer>
  );
};

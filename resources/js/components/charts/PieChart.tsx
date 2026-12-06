import React from 'react';
import { PieChart as RechartsPieChart, Pie, Cell, ResponsiveContainer, Tooltip, Legend, LabelList } from 'recharts';

interface PieChartProps {
  data: any[];
  dataKey: string;
  nameKey: string;
  height?: number;
  donut?: boolean;
  innerRadius?: number;
  outerRadius?: number;
  separatorNone?: boolean;
  activeIndex?: number;
  centerText?: string;
  showLabels?: boolean;
  showLegend?: boolean;
  showTooltip?: boolean;
}

const COLORS = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6'];

export const PieChart: React.FC<PieChartProps> = ({
  data,
  dataKey,
  nameKey,
  height = 350,
  donut = false,
  innerRadius = 0,
  outerRadius = 80,
  separatorNone = false,
  activeIndex,
  centerText,
  showLabels = false,
  showLegend = false,
  showTooltip = false
}) => {
  const isDark = typeof window !== 'undefined' && (document.documentElement.classList.contains('dark') || document.body.classList.contains('dark'));
  const isRTL = typeof window !== 'undefined' && (document.documentElement.dir === 'rtl' || document.body.classList.contains('rtl'));

  if (!data || !Array.isArray(data) || data.length === 0) {
    return (
      <div className="flex items-center justify-center h-full text-muted-foreground">
        No data available
      </div>
    );
  }

  return (
    <ResponsiveContainer width="100%" height={height}>
      <RechartsPieChart>
        <Pie
          data={data}
          cx="50%"
          cy="50%"
          innerRadius={donut ? (innerRadius || 60) : innerRadius}
          outerRadius={outerRadius}
          paddingAngle={separatorNone ? 0 : 5}
          dataKey={dataKey}
          nameKey={nameKey}
          label={showLabels}
          startAngle={90}
          endAngle={isRTL ? -270 : 450}
        >
          {data.map((entry, index) => (
            <Cell 
              key={`cell-${index}`} 
              fill={entry.color || COLORS[index % COLORS.length]}
              stroke={activeIndex === index ? (isDark ? '#f1f5f9' : '#333') : 'none'}
              strokeWidth={activeIndex === index ? 2 : 0}
            />
          ))}
        </Pie>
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
      </RechartsPieChart>
    </ResponsiveContainer>
  );
};

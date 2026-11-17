<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CompanyResource\Pages;
use App\Filament\Resources\CompanyResource\RelationManagers;
use App\Models\Company;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class CompanyResource extends Resource
{
    protected static ?string $model = \App\Models\Company::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('name')
                    ->required()
                    ->label('Nombre de la Empresa'),
                Forms\Components\TextInput::make('rif')
                    ->required()
                    ->label('RIF'),

                Forms\Components\TextInput::make('phone')
                    ->default('0000-000-0000')
                    ->label('Teléfono'),

                Forms\Components\TextInput::make('email')
                    ->default('ejemplo@empresa.com')
                    ->email()
                    ->label('Correo Electrónico'),

                Forms\Components\TextInput::make('address')
                    ->default('Sin dirección registrada')
                    ->label('Dirección'),

                Forms\Components\Select::make('status')
                    ->options([
                        'active' => 'Activa',
                        'trial' => 'Prueba',
                        'suspended' => 'Suspendida',
                    ])
                    ->default('trial'),
                Forms\Components\DatePicker::make('valid_until')
                    ->label('Fecha de Corte'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable(),
                Tables\Columns\TextColumn::make('status')->badge(),
                Tables\Columns\TextColumn::make('valid_until')
                    ->formatStateUsing(fn ($state) => $state ? $state->format('d/m/Y') : 'N/A'),
            ])
            ->filters([
                //
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\UsersRelationManager::class,
            RelationManagers\SellersRelationManager::class,
            RelationManagers\ProductsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCompanies::route('/'),
            'create' => Pages\CreateCompany::route('/create'),
            'edit' => Pages\EditCompany::route('/{record}/edit'),
        ];
    }
}
